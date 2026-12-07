using System;
using System.Collections.Concurrent;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Media;
using System.Threading;
using libzkfpcsharp;
using SolaraEnrollApp.Helpers;

namespace SolaraEnrollApp.Services
{
    public enum BiometricMode
    {
        Attendance,
        Enrollment
    }

    public class EnrollmentSnapshot
    {
        public bool Active { get; set; }
        public int Step { get; set; }
        public int TotalSteps { get; set; } = 3;
        public string Status { get; set; } = "idle"; // idle | waiting | progress | warning | completed | error | cancelled
        public string Message { get; set; } = "";
        public string UserName { get; set; } = "";
        public string? ImageBase64 { get; set; }
        public string? TemplateBase64 { get; set; }
        public bool Completed { get; set; }
        public bool AwaitingConfirmation { get; set; }
        public int PendingStep { get; set; }
        public bool DeviceConnected { get; set; }
        public long Sequence { get; set; }
    }

    public class BiometricEventLog
    {
        public DateTime Timestamp { get; set; } = DateTime.Now;
        public string Type { get; set; } = "INFO"; // ENTRADA | SALIDA | COOLDOWN | UNKNOWN | ENROLL | INFO | ERROR
        public string UserName { get; set; } = "";
        public int UserCodigo { get; set; }
        public string Message { get; set; } = "";
        public int Score { get; set; }
    }

    public class BiometricService : IDisposable
    {
        // Códigos de parámetros hardware ZK4500 / ZKFinger SDK
        private const int PARAM_WHITE_LED = 101;
        private const int PARAM_GREEN_LED = 102;
        private const int PARAM_RED_LED = 103;
        private const int PARAM_BUZZER = 104;
        private const int PARAM_IMAGE_SIZE = 106;

        private readonly AppConfig _config;
        private readonly DatabaseService _db;

        private readonly object _stateLock = new object();
        private readonly Dictionary<int, UserFingerprintRecord> _usersById = new Dictionary<int, UserFingerprintRecord>();
        private readonly Dictionary<int, byte[]> _extractedBmpCache = new Dictionary<int, byte[]>();
        private readonly ConcurrentDictionary<int, DateTime> _lastScanByUser = new ConcurrentDictionary<int, DateTime>();
        private readonly LinkedList<BiometricEventLog> _recentEvents = new LinkedList<BiometricEventLog>();
        private readonly ConcurrentQueue<Action> _hardwareActions = new ConcurrentQueue<Action>();

        private Thread? _workerThread;
        private volatile bool _running = false;
        private volatile bool _reloadRequested = false;
        private volatile bool _reconnectRequested = false;

        private IntPtr _devHandle = IntPtr.Zero;
        private IntPtr _dbHandle = IntPtr.Zero;
        private int _fpWidth = 0;
        private int _fpHeight = 0;
        private byte[] _fpBuffer = Array.Empty<byte>();
        private readonly byte[] _capTmp = new byte[2048];
        private bool _sdkInitialized = false;

        private BiometricMode _mode = BiometricMode.Attendance;
        private readonly byte[][] _enrollTemplates = new byte[3][];
        private int _enrollStep = 0;
        private bool _enrollAwaitingConfirmation = false;
        private byte[]? _pendingTemplate = null;
        private string? _pendingImageBase64 = null;
        private EnrollmentSnapshot _enrollSnapshot = new EnrollmentSnapshot();
        private DateTime _enrollStartedAt = DateTime.MinValue;
        private DateTime _lastUnknownNotify = DateTime.MinValue;
        private DateTime _lastTemplateRefresh = DateTime.MinValue;
        private DateTime _lastHeartbeatUtc = DateTime.MinValue;
        private int _heartbeatInFlight = 0;
        private DateTime _lastRemoteConfigSyncUtc = DateTime.MinValue;
        private int _remoteSyncInFlight = 0;
        private HashSet<string> _usbSnapshotWhenOpened = new HashSet<string>(StringComparer.OrdinalIgnoreCase);
        private DateTime _lastUsbSnapshotCheckUtc = DateTime.MinValue;
        private volatile bool _usbTopologyChanged = false;
        private long _usbChangeTickMs = 0;

        public bool DeviceConnected { get; private set; }
        public string DeviceStatusMessage { get; private set; } = "Iniciando lector biométrico...";
        public int LoadedTemplatesCount { get; private set; }
        public int LastAcquireRet { get; private set; }
        public long AcquirePollCount { get; private set; }
        public DateTime? LastFingerDetectedAt { get; private set; }
        public BiometricMode CurrentMode
        {
            get { lock (_stateLock) return _mode; }
        }

        public event Action<BiometricEventLog>? OnBiometricEvent;
        public event Action<string, bool, int, BiometricMode>? OnStatusChanged;
        public event Action<byte[]>? OnFingerprintImageCaptured;
        public event Action? OnRemoteBridgeConfigChanged;
        public Func<(int port, bool lanListening)>? GetBridgeRuntimeInfo { get; set; }

        public BiometricService(AppConfig config, DatabaseService db)
        {
            _config = config;
            _db = db;
            for (int i = 0; i < 3; i++)
                _enrollTemplates[i] = new byte[2048];
        }

        public void Start()
        {
            if (_running) return;
            _running = true;
            _workerThread = new Thread(WorkerLoop)
            {
                IsBackground = true,
                Name = "ZKTecoWorker"
            };
            // STA para compatibilidad con libzkfp.dll / drivers ZKTeco en Windows
            _workerThread.SetApartmentState(ApartmentState.STA);
            _workerThread.Start();
        }

        public void Stop()
        {
            _running = false;
            try
            {
                _workerThread?.Join(3000);
            }
            catch { }
            CloseDeviceAndSdk();
            DeviceConnected = false;
            // Reportar desconexión inmediata al servidor para alertar en el ERP sin esperar timeout
            var bridgeInfo = GetBridgeRuntimeInfo?.Invoke() ?? (_config.BridgePort, false);
            _db.UpsertBiometricHeartbeat(false, "Stopped", "Servicio biométrico detenido.", LoadedTemplatesCount, bridgeInfo.Item1, false);
        }

        public void RequestTemplateReload()
        {
            _reloadRequested = true;
        }

        public void RequestReconnect()
        {
            _reconnectRequested = true;
        }

        /// <summary>
        /// Llamado desde Form1.WndProc (WM_DEVICECHANGE) en cuanto Windows detecta
        /// la desconexión o conexión física de un dispositivo USB.
        /// </summary>
        public void NotifyUsbTopologyChanged()
        {
            Volatile.Write(ref _usbChangeTickMs, Environment.TickCount64);
            _usbTopologyChanged = true;
        }

        public void QueueLedTest(string kind)
        {
            _hardwareActions.Enqueue(() =>
            {
                if (!DeviceConnected || _devHandle == IntPtr.Zero) return;
                if (kind == "green")
                    SignalSuccess(beep: true);
                else if (kind == "red")
                    SignalError(beep: true);
                else if (kind == "beep")
                    PulseBeep(1, 130);
            });
        }

        public EnrollmentSnapshot StartEnrollment(string userName)
        {
            lock (_stateLock)
            {
                _mode = BiometricMode.Enrollment;
                _enrollStep = 0;
                _enrollAwaitingConfirmation = false;
                _pendingTemplate = null;
                _pendingImageBase64 = null;
                _enrollStartedAt = DateTime.UtcNow;
                for (int i = 0; i < 3; i++)
                    _enrollTemplates[i] = new byte[2048];

                _enrollSnapshot = new EnrollmentSnapshot
                {
                    Active = true,
                    Step = 0,
                    TotalSteps = 3,
                    Status = DeviceConnected ? "waiting" : "error",
                    Message = DeviceConnected
                        ? "Coloca el dedo en el lector biométrico (captura 1 de 3)..."
                        : "Lector biométrico ZKTeco desconectado. Conéctalo e intenta de nuevo.",
                    UserName = userName ?? "",
                    ImageBase64 = null,
                    TemplateBase64 = null,
                    Completed = false,
                    AwaitingConfirmation = false,
                    PendingStep = 0,
                    DeviceConnected = DeviceConnected,
                    Sequence = _enrollSnapshot.Sequence + 1
                };

                EmitStatus();
                EmitEvent(new BiometricEventLog
                {
                    Type = "ENROLL",
                    UserName = userName ?? "",
                    Message = $"Modo registro iniciado desde ERP web{(string.IsNullOrWhiteSpace(userName) ? "" : $" para {userName}")}."
                });

                return CloneSnapshot(_enrollSnapshot);
            }
        }

        public EnrollmentSnapshot GetEnrollmentSnapshot()
        {
            lock (_stateLock)
            {
                _enrollSnapshot.DeviceConnected = DeviceConnected;
                return CloneSnapshot(_enrollSnapshot);
            }
        }

        public EnrollmentSnapshot ConfirmEnrollmentStep()
        {
            bool mergedOk = false;
            bool mergedFailed = false;

            lock (_stateLock)
            {
                if (_mode != BiometricMode.Enrollment || !_enrollAwaitingConfirmation || _pendingTemplate == null)
                {
                    _enrollSnapshot.DeviceConnected = DeviceConnected;
                    return CloneSnapshot(_enrollSnapshot);
                }

                _enrollTemplates[_enrollStep] = _pendingTemplate;
                _enrollStep++;
                _enrollAwaitingConfirmation = false;
                _pendingTemplate = null;
                _enrollStartedAt = DateTime.UtcNow;

                if (_enrollStep < 3)
                {
                    _enrollSnapshot.Step = _enrollStep;
                    _enrollSnapshot.PendingStep = 0;
                    _enrollSnapshot.AwaitingConfirmation = false;
                    _enrollSnapshot.Status = "waiting";
                    _enrollSnapshot.ImageBase64 = null;
                    _enrollSnapshot.Message = $"Captura {_enrollStep} confirmada. Coloca el mismo dedo en el lector (captura {_enrollStep + 1} de 3)...";
                    _enrollSnapshot.Sequence++;
                }
                else
                {
                    byte[] mergedTemplate = new byte[2048];
                    int cbMerged = mergedTemplate.Length;
                    int mergeRet = zkfp2.DBMerge(
                        _dbHandle,
                        _enrollTemplates[0],
                        _enrollTemplates[1],
                        _enrollTemplates[2],
                        mergedTemplate,
                        ref cbMerged);

                    if (mergeRet == zkfperrdef.ZKFP_ERR_OK && cbMerged > 0)
                    {
                        byte[] finalTemplate = new byte[cbMerged];
                        Array.Copy(mergedTemplate, finalTemplate, cbMerged);

                        _enrollSnapshot.Step = 3;
                        _enrollSnapshot.PendingStep = 0;
                        _enrollSnapshot.AwaitingConfirmation = false;
                        _enrollSnapshot.Status = "completed";
                        _enrollSnapshot.Completed = true;
                        _enrollSnapshot.Active = false;
                        _enrollSnapshot.ImageBase64 = _pendingImageBase64;
                        _enrollSnapshot.TemplateBase64 = Convert.ToBase64String(finalTemplate);
                        _enrollSnapshot.Message = "¡Las 3 capturas fueron confirmadas! Guardando huella...";
                        _enrollSnapshot.Sequence++;
                        mergedOk = true;

                        // Regresar automáticamente a modo asistencia
                        _mode = BiometricMode.Attendance;
                        _enrollStep = 0;
                        EmitStatus();

                        EmitEvent(new BiometricEventLog
                        {
                            Type = "ENROLL",
                            UserName = _enrollSnapshot.UserName,
                            Message = $"Huella enrolada y confirmada exitosamente ({cbMerged} bytes)."
                        });
                    }
                    else
                    {
                        _enrollStep = 0;
                        _enrollAwaitingConfirmation = false;
                        _pendingTemplate = null;
                        mergedFailed = true;

                        _enrollSnapshot.Step = 0;
                        _enrollSnapshot.PendingStep = 0;
                        _enrollSnapshot.AwaitingConfirmation = false;
                        _enrollSnapshot.Status = "warning";
                        _enrollSnapshot.ImageBase64 = null;
                        _enrollSnapshot.Message = $"No se pudieron combinar las 3 capturas (código {mergeRet}). Intenta de nuevo desde la captura 1 de 3.";
                        _enrollSnapshot.Sequence++;
                    }
                }

                _enrollSnapshot.DeviceConnected = DeviceConnected;
            }

            if (mergedOk)
                QueueLedTest("green");
            else if (mergedFailed)
                QueueLedTest("red");

            lock (_stateLock) return CloneSnapshot(_enrollSnapshot);
        }

        public EnrollmentSnapshot RetryEnrollmentStep()
        {
            lock (_stateLock)
            {
                if (_mode != BiometricMode.Enrollment)
                {
                    _enrollSnapshot.DeviceConnected = DeviceConnected;
                    return CloneSnapshot(_enrollSnapshot);
                }

                _enrollAwaitingConfirmation = false;
                _pendingTemplate = null;
                _pendingImageBase64 = null;
                _enrollStartedAt = DateTime.UtcNow;

                _enrollSnapshot.AwaitingConfirmation = false;
                _enrollSnapshot.PendingStep = 0;
                _enrollSnapshot.Status = "waiting";
                _enrollSnapshot.ImageBase64 = null;
                _enrollSnapshot.Message = $"Vuelve a colocar el dedo en el lector (captura {_enrollStep + 1} de 3)...";
                _enrollSnapshot.Sequence++;
                _enrollSnapshot.DeviceConnected = DeviceConnected;
                return CloneSnapshot(_enrollSnapshot);
            }
        }

        public void CancelEnrollment()
        {
            lock (_stateLock)
            {
                if (_mode == BiometricMode.Enrollment)
                {
                    _mode = BiometricMode.Attendance;
                    _enrollStep = 0;
                    _enrollAwaitingConfirmation = false;
                    _pendingTemplate = null;
                    _pendingImageBase64 = null;
                    _enrollSnapshot = new EnrollmentSnapshot
                    {
                        Active = false,
                        Step = 0,
                        TotalSteps = 3,
                        Status = "cancelled",
                        Message = "Registro cancelado. Lector en modo asistencia.",
                        Completed = false,
                        AwaitingConfirmation = false,
                        PendingStep = 0,
                        DeviceConnected = DeviceConnected,
                        Sequence = _enrollSnapshot.Sequence + 1
                    };
                    EmitStatus();
                    EmitEvent(new BiometricEventLog
                    {
                        Type = "INFO",
                        Message = "Modo registro finalizado. Lector de nuevo en modo asistencia."
                    });
                }
            }
        }

        public List<BiometricEventLog> GetRecentEvents(int max = 20)
        {
            lock (_recentEvents)
            {
                return _recentEvents.Take(max).ToList();
            }
        }

        private void WorkerLoop()
        {
            int consecutiveFatalErrors = 0;

            while (_running)
            {
                try
                {
                    if (_reconnectRequested)
                    {
                        _reconnectRequested = false;
                        CloseDeviceAndSdk();
                        Thread.Sleep(500);
                    }

                    if (!DeviceConnected)
                    {
                        _usbTopologyChanged = false;
                        SyncRemoteConfigIfDue(force: false);
                        if (!TryOpenDevice())
                        {
                            PublishHeartbeatIfDue(force: false);
                            // Esperar hasta 3s pero despertar al instante si se conecta un USB
                            for (int i = 0; i < 15 && _running && !_usbTopologyChanged && !_reconnectRequested; i++)
                            {
                                Thread.Sleep(200);
                            }
                            continue;
                        }
                        _usbSnapshotWhenOpened = UsbDeviceWatcher.GetPresentUsbDevices();
                        _lastUsbSnapshotCheckUtc = DateTime.UtcNow;
                        LoadTemplatesIntoSdk();
                        PublishHeartbeatIfDue(force: true);
                        consecutiveFatalErrors = 0;
                    }

                    SyncRemoteConfigIfDue(force: false);

                    // Verificar desconexión física del lector USB:
                    // (El SDK libzkfp sigue devolviendo -8 indefinidamente al desconectar un lector ya abierto)
                    bool needVerifyHardware = false;
                    if (_usbTopologyChanged)
                    {
                        long elapsedMs = Environment.TickCount64 - Volatile.Read(ref _usbChangeTickMs);
                        if (elapsedMs >= 350)
                        {
                            _usbTopologyChanged = false;
                            needVerifyHardware = true;
                        }
                    }
                    else if ((DateTime.UtcNow - _lastUsbSnapshotCheckUtc).TotalSeconds >= 2.5)
                    {
                        _lastUsbSnapshotCheckUtc = DateTime.UtcNow;
                        if (_usbSnapshotWhenOpened.Count > 0)
                        {
                            var currentUsb = UsbDeviceWatcher.GetPresentUsbDevices();
                            if (currentUsb.Count > 0)
                            {
                                foreach (var prevId in _usbSnapshotWhenOpened)
                                {
                                    if (!currentUsb.Contains(prevId))
                                    {
                                        needVerifyHardware = true;
                                        break;
                                    }
                                }
                            }
                        }
                    }

                    if (needVerifyHardware)
                    {
                        VerifyHardwareStillConnected();
                        if (!DeviceConnected)
                        {
                            continue;
                        }
                    }

                    PublishHeartbeatIfDue(force: false);

                    // Ejecutar acciones de prueba de LED/Buzzer solicitadas desde UI (en este mismo hilo USB)
                    while (_hardwareActions.TryDequeue(out var hwAction))
                    {
                        try { hwAction(); } catch { }
                    }

                    // Recarga periódica o solicitada tras registrar una huella desde el ERP
                    bool shouldPeriodicRefresh =
                        CurrentMode == BiometricMode.Attendance &&
                        (DateTime.UtcNow - _lastTemplateRefresh).TotalSeconds >= Math.Max(20, _config.TemplateRefreshSeconds);

                    if (_reloadRequested || shouldPeriodicRefresh)
                    {
                        _reloadRequested = false;
                        LoadTemplatesIntoSdk();
                    }

                    // Auto-cancelar enrolamiento abandonado tras 3 minutos de inactividad
                    lock (_stateLock)
                    {
                        if (_mode == BiometricMode.Enrollment &&
                            !_enrollSnapshot.Completed &&
                            (DateTime.UtcNow - _enrollStartedAt).TotalMinutes >= 3)
                        {
                            _mode = BiometricMode.Attendance;
                            _enrollStep = 0;
                            _enrollSnapshot.Active = false;
                            _enrollSnapshot.Status = "cancelled";
                            _enrollSnapshot.Message = "Tiempo de espera agotado. Lector restaurado a modo asistencia.";
                            _enrollSnapshot.Sequence++;
                            EmitStatus();
                        }
                    }

                    // Mientras el usuario revisa la captura en el ERP web, no leer nuevas huellas
                    bool waitingUserConfirmation;
                    lock (_stateLock)
                    {
                        waitingUserConfirmation = _mode == BiometricMode.Enrollment && _enrollAwaitingConfirmation;
                    }
                    if (waitingUserConfirmation)
                    {
                        Thread.Sleep(120);
                        continue;
                    }

                    int cbCapTmp = 2048;
                    int ret = zkfp2.AcquireFingerprint(_devHandle, _fpBuffer, _capTmp, ref cbCapTmp);
                    LastAcquireRet = ret;
                    AcquirePollCount++;

                    if (ret == zkfperrdef.ZKFP_ERR_OK)
                    {
                        consecutiveFatalErrors = 0;
                        LastFingerDetectedAt = DateTime.Now;

                        // Pitido inmediato al detectar el dedo sobre el lector
                        PulseBeep(1, 90);

                        byte[] templateCopy = new byte[cbCapTmp];
                        Array.Copy(_capTmp, templateCopy, cbCapTmp);

                        byte[] bmpBytes = BuildBmpBytes(_fpBuffer, _fpWidth, _fpHeight);
                        OnFingerprintImageCaptured?.Invoke(bmpBytes);

                        BiometricMode modeNow;
                        lock (_stateLock) modeNow = _mode;

                        if (modeNow == BiometricMode.Enrollment)
                        {
                            HandleEnrollmentCapture(templateCopy, bmpBytes);
                        }
                        else
                        {
                            HandleAttendanceCapture(templateCopy);
                        }

                        // Pausa corta para que el usuario levante el dedo
                        Thread.Sleep(400);
                    }
                    else if (ret == zkfperrdef.ZKFP_ERR_CAPTURE || ret == zkfperrdef.ZKFP_ERR_TIMEOUT)
                    {
                        // Normal: no hay dedo sobre el lector
                        consecutiveFatalErrors = 0;
                        Thread.Sleep(60);
                    }
                    else if (ret == zkfperrdef.ZKFP_ERR_EXTRACT_FP)
                    {
                        // Dedo detectado pero lectura de baja calidad
                        consecutiveFatalErrors = 0;
                        SignalError(beep: true, ledMs: 450);

                        lock (_stateLock)
                        {
                            if (_mode == BiometricMode.Enrollment && !_enrollSnapshot.Completed)
                            {
                                _enrollSnapshot.Status = "warning";
                                _enrollSnapshot.Message = "No se pudo leer bien la huella. Presiona el dedo firme y centrado sobre el sensor.";
                                _enrollSnapshot.Sequence++;
                            }
                        }
                        EmitEvent(new BiometricEventLog
                        {
                            Type = "INFO",
                            Message = "Dedo detectado pero imagen borrosa (código -9). Vuelve a colocar el dedo."
                        });
                        Thread.Sleep(250);
                    }
                    else
                    {
                        consecutiveFatalErrors++;
                        EmitEvent(new BiometricEventLog
                        {
                            Type = "ERROR",
                            Message = $"Error de captura del lector (código {ret})."
                        });

                        if (consecutiveFatalErrors >= 5 ||
                            ret == zkfperrdef.ZKFP_ERR_NO_DEVICE ||
                            ret == zkfperrdef.ZKFP_ERR_INVALID_HANDLE ||
                            ret == zkfperrdef.ZKFP_ERR_NOT_OPENED)
                        {
                            DeviceConnected = false;
                            DeviceStatusMessage = $"Lector desconectado (código {ret}). Reintentando conexión...";
                            EmitStatus();
                            CloseDeviceAndSdk();
                            Thread.Sleep(2000);
                        }
                        else
                        {
                            Thread.Sleep(250);
                        }
                    }
                }
                catch (Exception ex)
                {
                    DeviceConnected = false;
                    DeviceStatusMessage = $"Error en lector: {ex.Message}";
                    EmitStatus();
                    EmitEvent(new BiometricEventLog
                    {
                        Type = "ERROR",
                        Message = DeviceStatusMessage
                    });
                    CloseDeviceAndSdk();
                    Thread.Sleep(3000);
                }
            }
        }

        /// <summary>
        /// Verifica contra el SDK ZKTeco si el lector sigue físicamente conectado tras un cambio USB.
        /// Si el cable del lector fue desconectado, marca inmediatamente DeviceConnected = false y reporta a MySQL.
        /// Si se desconectó otro periférico USB (ej. mouse), reabre el lector de forma transparente.
        /// </summary>
        private void VerifyHardwareStillConnected()
        {
            CloseDeviceAndSdk();
            if (!TryOpenDevice())
            {
                EmitEvent(new BiometricEventLog
                {
                    Type = "ERROR",
                    Message = "Lector biométrico desconectado físicamente (USB retirado). Esperando reconexión..."
                });
                return;
            }

            // El lector sigue conectado (el cambio USB fue de otro dispositivo); refrescar caché y snapshot
            _usbSnapshotWhenOpened = UsbDeviceWatcher.GetPresentUsbDevices();
            _lastUsbSnapshotCheckUtc = DateTime.UtcNow;
            LoadTemplatesIntoSdk();
        }

        private bool TryOpenDevice()
        {
            try
            {
                int ret = zkfp2.Init();
                if (ret != zkfperrdef.ZKFP_ERR_OK && ret != zkfperrdef.ZKFP_ERR_ALREADY_INIT)
                {
                    DeviceConnected = false;
                    DeviceStatusMessage = $"No se pudo inicializar SDK ZKTeco (código {ret}). Verifica drivers.";
                    EmitStatus();
                    return false;
                }
                _sdkInitialized = true;

                int count = zkfp2.GetDeviceCount();
                if (count <= 0)
                {
                    DeviceConnected = false;
                    DeviceStatusMessage = "Esperando lector biométrico ZKTeco por USB...";
                    EmitStatus();
                    zkfp2.Terminate();
                    _sdkInitialized = false;
                    return false;
                }

                _devHandle = zkfp2.OpenDevice(0);
                if (_devHandle == IntPtr.Zero)
                {
                    DeviceConnected = false;
                    DeviceStatusMessage = "Lector detectado pero no se pudo abrir. Verifica que no esté en uso.";
                    EmitStatus();
                    zkfp2.Terminate();
                    _sdkInitialized = false;
                    return false;
                }

                _dbHandle = zkfp2.DBInit();
                if (_dbHandle == IntPtr.Zero)
                {
                    zkfp2.CloseDevice(_devHandle);
                    _devHandle = IntPtr.Zero;
                    DeviceConnected = false;
                    DeviceStatusMessage = "No se pudo inicializar la caché biométrica ZKTeco.";
                    EmitStatus();
                    return false;
                }

                byte[] paramValue = new byte[4];
                int size = 4;
                zkfp2.GetParameters(_devHandle, 1, paramValue, ref size);
                zkfp2.ByteArray2Int(paramValue, ref _fpWidth);

                size = 4;
                zkfp2.GetParameters(_devHandle, 2, paramValue, ref size);
                zkfp2.ByteArray2Int(paramValue, ref _fpHeight);

                size = 4;
                int imgSize = 0;
                if (zkfp2.GetParameters(_devHandle, PARAM_IMAGE_SIZE, paramValue, ref size) == zkfperrdef.ZKFP_ERR_OK)
                    zkfp2.ByteArray2Int(paramValue, ref imgSize);

                if (_fpWidth <= 0 || _fpHeight <= 0)
                {
                    _fpWidth = 280;
                    _fpHeight = 365;
                }

                int bufLen = Math.Max(_fpWidth * _fpHeight, imgSize);
                _fpBuffer = new byte[bufLen];

                DeviceConnected = true;
                DeviceStatusMessage = $"Lector ZKTeco conectado ({_fpWidth}x{_fpHeight})";
                EmitStatus();
                EmitEvent(new BiometricEventLog
                {
                    Type = "INFO",
                    Message = DeviceStatusMessage
                });

                return true;
            }
            catch (DllNotFoundException)
            {
                DeviceConnected = false;
                DeviceStatusMessage = "No se encontró libzkfp.dll. Instala el driver/SDK ZKFinger en Windows.";
                EmitStatus();
                return false;
            }
            catch (Exception ex)
            {
                DeviceConnected = false;
                DeviceStatusMessage = $"Error al abrir lector: {ex.Message}";
                EmitStatus();
                return false;
            }
        }

        private void CloseDeviceAndSdk()
        {
            try
            {
                if (_devHandle != IntPtr.Zero)
                {
                    SetDeviceParam(PARAM_GREEN_LED, 0);
                    SetDeviceParam(PARAM_RED_LED, 0);
                    SetDeviceParam(PARAM_BUZZER, 0);
                }
            }
            catch { }

            try
            {
                if (_dbHandle != IntPtr.Zero)
                {
                    zkfp2.DBFree(_dbHandle);
                    _dbHandle = IntPtr.Zero;
                }
            }
            catch { }

            try
            {
                if (_devHandle != IntPtr.Zero)
                {
                    zkfp2.CloseDevice(_devHandle);
                    _devHandle = IntPtr.Zero;
                }
            }
            catch { }

            try
            {
                if (_sdkInitialized)
                {
                    zkfp2.Terminate();
                    _sdkInitialized = false;
                }
            }
            catch { }

            DeviceConnected = false;
        }

        // =================== CONTROL DE LEDs Y PITIDO EN LECTOR ZK4500 ===================

        private void SetDeviceParam(int paramCode, int value)
        {
            if (_devHandle == IntPtr.Zero) return;
            try
            {
                byte[] buf = new byte[4];
                zkfp2.Int2ByteArray(value, buf);
                zkfp2.SetParameters(_devHandle, paramCode, buf, 4);
            }
            catch { }
        }

        private void PulseBeep(int count = 1, int durationMs = 100)
        {
            if (_devHandle == IntPtr.Zero) return;
            for (int i = 0; i < count; i++)
            {
                SetDeviceParam(PARAM_BUZZER, 1);
                Thread.Sleep(durationMs);
                SetDeviceParam(PARAM_BUZZER, 0);
                if (i + 1 < count) Thread.Sleep(70);
            }
        }

        private void SignalSuccess(bool beep = false, int ledMs = 650)
        {
            if (_devHandle != IntPtr.Zero)
            {
                SetDeviceParam(PARAM_RED_LED, 0);
                SetDeviceParam(PARAM_GREEN_LED, 1);
                if (beep)
                {
                    PulseBeep(1, 110);
                    int rem = Math.Max(100, ledMs - 110);
                    Thread.Sleep(rem);
                }
                else
                {
                    Thread.Sleep(ledMs);
                }
                SetDeviceParam(PARAM_GREEN_LED, 0);
            }
            PlayPcSound(true);
        }

        private void SignalError(bool beep = true, int ledMs = 700)
        {
            if (_devHandle != IntPtr.Zero)
            {
                SetDeviceParam(PARAM_GREEN_LED, 0);
                SetDeviceParam(PARAM_RED_LED, 1);
                if (beep)
                {
                    PulseBeep(2, 90);
                    int rem = Math.Max(150, ledMs - 250);
                    Thread.Sleep(rem);
                }
                else
                {
                    Thread.Sleep(ledMs);
                }
                SetDeviceParam(PARAM_RED_LED, 0);
            }
            PlayPcSound(false);
        }

        private void LoadTemplatesIntoSdk()
        {
            if (_dbHandle == IntPtr.Zero) return;

            try
            {
                var users = _db.LoadActiveUserFingerprints();
                zkfp2.DBClear(_dbHandle);

                var newMap = new Dictionary<int, UserFingerprintRecord>();
                int loaded = 0;

                foreach (var u in users)
                {
                    byte[]? templateBytes = ResolveTemplate(u);
                    if (templateBytes == null || templateBytes.Length == 0)
                        continue;

                    int addRet = zkfp2.DBAdd(_dbHandle, u.Id, templateBytes);
                    if (addRet == zkfperrdef.ZKFP_ERR_OK)
                    {
                        newMap[u.Id] = u;
                        loaded++;
                    }
                }

                lock (_stateLock)
                {
                    _usersById.Clear();
                    foreach (var kv in newMap)
                        _usersById[kv.Key] = kv.Value;
                    LoadedTemplatesCount = loaded;
                }

                _lastTemplateRefresh = DateTime.UtcNow;
                EmitStatus();
            }
            catch (Exception ex)
            {
                EmitEvent(new BiometricEventLog
                {
                    Type = "ERROR",
                    Message = $"No se pudieron cargar huellas de MySQL: {ex.Message}"
                });
            }
        }

        private byte[]? ResolveTemplate(UserFingerprintRecord user)
        {
            byte[]? candidate = user.Huella ?? user.Huella2 ?? user.Huella3;
            if (candidate == null || candidate.Length < 10)
                return null;

            bool isBmp = candidate.Length > 2 && candidate[0] == 0x42 && candidate[1] == 0x4D; // "BM"
            if (!isBmp)
                return candidate;

            if (_extractedBmpCache.TryGetValue(user.Id, out var cached))
                return cached;

            // Compatibilidad con registros BMP antiguos usando un handle temporal aislado
            string tempFile = Path.Combine(Path.GetTempPath(), $"solara_fp_{user.Id}.bmp");
            IntPtr tempDb = IntPtr.Zero;
            try
            {
                File.WriteAllBytes(tempFile, candidate);
                tempDb = zkfp2.DBInit();
                if (tempDb == IntPtr.Zero) return null;

                byte[] extracted = new byte[2048];
                int cbExtracted = extracted.Length;
                int ret = zkfp2.ExtractFromImage(tempDb, tempFile, 500, extracted, ref cbExtracted);
                if (ret == zkfperrdef.ZKFP_ERR_OK && cbExtracted > 0)
                {
                    byte[] trimmed = new byte[cbExtracted];
                    Array.Copy(extracted, trimmed, cbExtracted);
                    _extractedBmpCache[user.Id] = trimmed;
                    return trimmed;
                }
            }
            catch { }
            finally
            {
                if (tempDb != IntPtr.Zero)
                {
                    try { zkfp2.DBFree(tempDb); } catch { }
                }
                try { if (File.Exists(tempFile)) File.Delete(tempFile); } catch { }
            }

            return null;
        }

        private void HandleAttendanceCapture(byte[] capTmp)
        {
            if (_dbHandle == IntPtr.Zero) return;

            int fid = 0;
            int score = 0;
            int ret = zkfp2.DBIdentify(_dbHandle, capTmp, ref fid, ref score);

            if (ret == zkfperrdef.ZKFP_ERR_OK && fid > 0 && score >= _config.MinMatchScore)
            {
                UserFingerprintRecord? user;
                lock (_stateLock)
                {
                    _usersById.TryGetValue(fid, out user);
                }

                if (user == null)
                {
                    SignalError(beep: true);
                    return;
                }

                // Antirrebote / Cooldown para evitar doble escaneo accidental
                var now = DateTime.UtcNow;
                if (_lastScanByUser.TryGetValue(user.Id, out DateTime lastScan))
                {
                    int elapsed = (int)(now - lastScan).TotalSeconds;
                    if (elapsed < _config.CooldownSeconds)
                    {
                        int remaining = _config.CooldownSeconds - elapsed;
                        SignalError(beep: true, ledMs: 500);
                        EmitEvent(new BiometricEventLog
                        {
                            Type = "COOLDOWN",
                            UserName = user.NombreCompleto,
                            UserCodigo = user.Codigo,
                            Score = score,
                            Message = $"Asistencia ya registrada hace {elapsed}s. Espera {remaining}s para volver a checar."
                        });
                        return;
                    }
                }

                var result = _db.RegisterAttendance(user);
                if (result.Success)
                {
                    _lastScanByUser[user.Id] = now;
                    SignalSuccess(beep: false, ledMs: 800);
                    EmitEvent(new BiometricEventLog
                    {
                        Type = result.ActionType,
                        UserName = result.UserName,
                        UserCodigo = result.UserCodigo,
                        Score = score,
                        Message = result.Message
                    });
                }
                else
                {
                    SignalError(beep: true, ledMs: 800);
                    EmitEvent(new BiometricEventLog
                    {
                        Type = "ERROR",
                        UserName = result.UserName,
                        UserCodigo = result.UserCodigo,
                        Score = score,
                        Message = result.Message
                    });
                }
            }
            else
            {
                SignalError(beep: true, ledMs: 700);
                if ((DateTime.UtcNow - _lastUnknownNotify).TotalSeconds >= 2.0)
                {
                    _lastUnknownNotify = DateTime.UtcNow;
                    EmitEvent(new BiometricEventLog
                    {
                        Type = "UNKNOWN",
                        Score = score,
                        Message = LoadedTemplatesCount == 0
                            ? "No hay huellas registradas en el sistema."
                            : "Huella no reconocida. Intenta nuevamente."
                    });
                }
            }
        }

        private void HandleEnrollmentCapture(byte[] capTmp, byte[] bmpBytes)
        {
            string imgB64 = Convert.ToBase64String(bmpBytes);
            bool validCapture = false;

            lock (_stateLock)
            {
                if (_mode != BiometricMode.Enrollment || _enrollSnapshot.Completed || _enrollAwaitingConfirmation)
                    return;

                _enrollStartedAt = DateTime.UtcNow;

                // Validar que las capturas 2 y 3 correspondan al MISMO dedo que la captura 1
                if (_enrollStep > 0)
                {
                    int matchScore = zkfp2.DBMatch(_dbHandle, _enrollTemplates[0], capTmp);
                    if (matchScore <= 0)
                    {
                        _enrollSnapshot.Status = "warning";
                        _enrollSnapshot.AwaitingConfirmation = false;
                        _enrollSnapshot.ImageBase64 = imgB64;
                        _enrollSnapshot.Message = $"El dedo no coincide con la primera captura. Coloca el mismo dedo (captura {_enrollStep + 1} de 3).";
                        _enrollSnapshot.Sequence++;
                        SignalError(beep: true, ledMs: 650);
                        return;
                    }
                }

                // Guardar temporalmente y esperar confirmación visual del operador en el ERP web
                _pendingTemplate = capTmp;
                _pendingImageBase64 = imgB64;
                _enrollAwaitingConfirmation = true;
                validCapture = true;

                int capturingNumber = _enrollStep + 1;
                _enrollSnapshot.Step = _enrollStep;
                _enrollSnapshot.PendingStep = capturingNumber;
                _enrollSnapshot.AwaitingConfirmation = true;
                _enrollSnapshot.Status = "confirm";
                _enrollSnapshot.ImageBase64 = imgB64;
                _enrollSnapshot.Message = $"Captura {capturingNumber} de 3 tomada. Verifica si la huella se ve clara y nítida o repítela.";
                _enrollSnapshot.Sequence++;
            }

            if (validCapture)
                SignalSuccess(beep: false, ledMs: 450);
        }

        private byte[] BuildBmpBytes(byte[] rawBuffer, int width, int height)
        {
            var ms = new MemoryStream();
            try
            {
                BitmapFormat.GetBitmap(rawBuffer, width, height, ref ms);
                return ms.ToArray();
            }
            finally
            {
                ms.Dispose();
            }
        }

        private void PlayPcSound(bool ok)
        {
            if (!_config.EnableSoundFeedback) return;
            try
            {
                if (ok) SystemSounds.Asterisk.Play();
                else SystemSounds.Hand.Play();
            }
            catch { }
        }

        private void EmitStatus()
        {
            OnStatusChanged?.Invoke(DeviceStatusMessage, DeviceConnected, LoadedTemplatesCount, CurrentMode);
            PublishHeartbeatIfDue(force: true);
        }

        public void ForceHeartbeat()
        {
            PublishHeartbeatIfDue(force: true);
        }

        private void SyncRemoteConfigIfDue(bool force)
        {
            var now = DateTime.UtcNow;
            if (!force && (now - _lastRemoteConfigSyncUtc).TotalSeconds < 30)
                return;

            if (Interlocked.CompareExchange(ref _remoteSyncInFlight, 1, 0) != 0)
                return;

            _lastRemoteConfigSyncUtc = now;
            ThreadPool.QueueUserWorkItem(_ =>
            {
                try
                {
                    var (changed, bridgeRestart) = _db.SyncRemoteConfigFromDb(_config);
                    if (changed)
                    {
                        EmitEvent(new BiometricEventLog
                        {
                            Type = "INFO",
                            Message = bridgeRestart
                                ? $"Configuración remota actualizada desde Solara Web (puerto {_config.BridgePort}, LAN={(_config.ListenOnLan ? "Sí" : "No")}). Reiniciando puente..."
                                : "Parámetros biométricos sincronizados desde Solara Web."
                        });
                    }
                    if (bridgeRestart)
                    {
                        OnRemoteBridgeConfigChanged?.Invoke();
                    }
                    if (changed)
                    {
                        PublishHeartbeatIfDue(force: true);
                    }
                }
                finally
                {
                    Interlocked.Exchange(ref _remoteSyncInFlight, 0);
                }
            });
        }

        private void PublishHeartbeatIfDue(bool force)
        {
            var now = DateTime.UtcNow;
            if (!force && (now - _lastHeartbeatUtc).TotalSeconds < 15)
                return;

            if (Interlocked.CompareExchange(ref _heartbeatInFlight, 1, 0) != 0)
                return;

            _lastHeartbeatUtc = now;
            bool connected = DeviceConnected;
            string mode = CurrentMode.ToString();
            string msg = DeviceStatusMessage;
            int templates = LoadedTemplatesCount;
            var bridgeInfo = GetBridgeRuntimeInfo?.Invoke() ?? (_config.BridgePort, false);

            ThreadPool.QueueUserWorkItem(_ =>
            {
                try
                {
                    _db.UpsertBiometricHeartbeat(connected, mode, msg, templates, bridgeInfo.Item1, bridgeInfo.Item2);
                }
                finally
                {
                    Interlocked.Exchange(ref _heartbeatInFlight, 0);
                }
            });
        }

        private void EmitEvent(BiometricEventLog evt)
        {
            lock (_recentEvents)
            {
                _recentEvents.AddFirst(evt);
                while (_recentEvents.Count > 100)
                    _recentEvents.RemoveLast();
            }
            OnBiometricEvent?.Invoke(evt);
        }

        private static EnrollmentSnapshot CloneSnapshot(EnrollmentSnapshot s)
        {
            return new EnrollmentSnapshot
            {
                Active = s.Active,
                Step = s.Step,
                TotalSteps = s.TotalSteps,
                Status = s.Status,
                Message = s.Message,
                UserName = s.UserName,
                ImageBase64 = s.ImageBase64,
                TemplateBase64 = s.TemplateBase64,
                Completed = s.Completed,
                AwaitingConfirmation = s.AwaitingConfirmation,
                PendingStep = s.PendingStep,
                DeviceConnected = s.DeviceConnected,
                Sequence = s.Sequence
            };
        }

        public void Dispose()
        {
            Stop();
        }
    }
}
