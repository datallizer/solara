using System;
using System.Drawing;
using System.IO;
using System.Windows.Forms;
using SolaraEnrollApp.Services;

namespace SolaraEnrollApp
{
    public partial class Form1 : Form
    {
        private readonly bool _startInBackground;
        private readonly AppConfig _config;
        private readonly DatabaseService _db;
        private readonly BiometricService _biometric;
        private readonly LocalBridgeServer _bridge;

        private NotifyIcon? _trayIcon;
        private ToolStripMenuItem? _trayAutoStartItem;
        private ToolStripMenuItem? _trayStatusItem;
        private bool _forceExit = false;
        private bool _servicesStarted = false;
        private IntPtr _usbNotifyHandle = IntPtr.Zero;

        // Controles de la ventana de monitoreo
        private Label _lblReaderStatus = null!;
        private Label _lblModeStatus = null!;
        private Label _lblTemplatesCount = null!;
        private Label _lblBridgeStatus = null!;
        private CheckBox _chkAutoStart = null!;
        private PictureBox _picFingerprint = null!;
        private DataGridView _gridLogs = null!;

        public Form1(bool startInBackground = false)
        {
            _startInBackground = startInBackground;
            InitializeComponent();

            _config = AppConfig.Load();
            _db = new DatabaseService(_config);
            _biometric = new BiometricService(_config, _db);
            _bridge = new LocalBridgeServer(_biometric, _config);

            BuildUi();
            SetupTrayIcon();

            _biometric.OnStatusChanged += Biometric_OnStatusChanged;
            _biometric.OnBiometricEvent += Biometric_OnBiometricEvent;
            _biometric.OnFingerprintImageCaptured += Biometric_OnFingerprintImageCaptured;
            _biometric.GetBridgeRuntimeInfo = () => (_bridge.ActivePort, _bridge.IsLanListening);
            _biometric.OnRemoteBridgeConfigChanged += () =>
            {
                _bridge.Restart();
                UpdateBridgeStatusUi();
                _biometric.ForceHeartbeat();
            };

            Load += Form1_Load;
            FormClosing += Form1_FormClosing;
            Resize += Form1_Resize;
        }

        private void StartServicesOnce()
        {
            if (_servicesStarted) return;
            _servicesStarted = true;
            if (IsHandleCreated && _usbNotifyHandle == IntPtr.Zero)
            {
                _usbNotifyHandle = UsbDeviceWatcher.RegisterUsbNotification(Handle);
            }
            // Sincronizar configuración remota antes de levantar el puente HTTP
            _db.SyncRemoteConfigFromDb(_config);
            _bridge.Start();
            UpdateBridgeStatusUi();
            _biometric.Start();
        }

        protected override void WndProc(ref Message m)
        {
            if (m.Msg == UsbDeviceWatcher.WM_DEVICECHANGE)
            {
                int evt = m.WParam.ToInt32();
                if (evt == UsbDeviceWatcher.DBT_DEVNODES_CHANGED ||
                    evt == UsbDeviceWatcher.DBT_DEVICEREMOVECOMPLETE ||
                    evt == UsbDeviceWatcher.DBT_DEVICEARRIVAL)
                {
                    _biometric?.NotifyUsbTopologyChanged();
                }
            }
            base.WndProc(ref m);
        }

        private void Form1_Load(object? sender, EventArgs e)
        {
            StartServicesOnce();
        }

        protected override void SetVisibleCore(bool value)
        {
            if (_startInBackground && !IsHandleCreated)
            {
                CreateHandle();
                ShowInTaskbar = false;
                StartServicesOnce();
                base.SetVisibleCore(false);
                return;
            }
            base.SetVisibleCore(value);
        }

        private void BuildUi()
        {
            MinimumSize = new Size(820, 520);
            StartPosition = FormStartPosition.CenterScreen;
            BackColor = Color.FromArgb(245, 247, 250);
            Font = new Font("Segoe UI", 9.5f);

            var iconPath = Path.Combine(AppContext.BaseDirectory, "assets", "ics.ico");
            if (File.Exists(iconPath))
            {
                try { Icon = new Icon(iconPath); } catch { }
            }

            // Encabezado
            var header = new Panel
            {
                Dock = DockStyle.Top,
                Height = 64,
                BackColor = Color.FromArgb(24, 30, 42),
                Padding = new Padding(18, 12, 18, 10)
            };

            var lblTitle = new Label
            {
                Text = "SOLARA BIOMÉTRICO",
                ForeColor = Color.White,
                Font = new Font("Segoe UI", 14f, FontStyle.Bold),
                AutoSize = true,
                Location = new Point(18, 10)
            };

            var lblSub = new Label
            {
                Text = "Asistencia automática en segundo plano + Puente web para registro de huellas",
                ForeColor = Color.FromArgb(170, 184, 204),
                Font = new Font("Segoe UI", 9f),
                AutoSize = true,
                Location = new Point(19, 36)
            };

            header.Controls.Add(lblTitle);
            header.Controls.Add(lblSub);

            // Panel izquierdo: Estado + Vista previa + Controles
            var leftPanel = new Panel
            {
                Dock = DockStyle.Left,
                Width = 300,
                Padding = new Padding(14),
                BackColor = Color.White
            };

            var lblSecStatus = new Label
            {
                Text = "ESTADO DEL SERVICIO",
                Font = new Font("Segoe UI", 9f, FontStyle.Bold),
                ForeColor = Color.FromArgb(90, 100, 115),
                Location = new Point(14, 14),
                AutoSize = true
            };

            _lblReaderStatus = new Label
            {
                Text = "Lector: Iniciando...",
                Font = new Font("Segoe UI", 9.5f, FontStyle.Bold),
                ForeColor = Color.DarkOrange,
                Location = new Point(14, 38),
                Size = new Size(270, 38)
            };

            _lblModeStatus = new Label
            {
                Text = "Modo actual: Asistencia automática",
                ForeColor = Color.FromArgb(30, 90, 180),
                Location = new Point(14, 80),
                Size = new Size(270, 22)
            };

            _lblTemplatesCount = new Label
            {
                Text = "Huellas cargadas: 0",
                ForeColor = Color.FromArgb(40, 48, 60),
                Location = new Point(14, 104),
                Size = new Size(270, 22)
            };

            _lblBridgeStatus = new Label
            {
                Text = $"API Web local: http://127.0.0.1:{_config.BridgePort}",
                ForeColor = Color.FromArgb(30, 130, 76),
                Location = new Point(14, 128),
                Size = new Size(270, 36)
            };

            _picFingerprint = new PictureBox
            {
                Location = new Point(55, 174),
                Size = new Size(180, 190),
                BorderStyle = BorderStyle.FixedSingle,
                BackColor = Color.FromArgb(248, 250, 252),
                SizeMode = PictureBoxSizeMode.Zoom
            };

            _chkAutoStart = new CheckBox
            {
                Text = "Iniciar automáticamente con Windows",
                Checked = StartupManager.IsAutoStartEnabled(),
                Location = new Point(14, 376),
                Size = new Size(270, 24)
            };
            _chkAutoStart.CheckedChanged += (_, _) => ToggleAutoStart(_chkAutoStart.Checked);

            var btnReload = new Button
            {
                Text = "Recargar huellas de BD",
                Location = new Point(14, 408),
                Size = new Size(130, 34),
                FlatStyle = FlatStyle.Flat,
                BackColor = Color.FromArgb(37, 99, 235),
                ForeColor = Color.White
            };
            btnReload.FlatAppearance.BorderSize = 0;
            btnReload.Click += (_, _) =>
            {
                _biometric.RequestTemplateReload();
                AddLogRow(new BiometricEventLog { Type = "INFO", Message = "Recarga manual de huellas solicitada." });
            };

            var btnReconnect = new Button
            {
                Text = "Reconectar lector",
                Location = new Point(152, 408),
                Size = new Size(130, 34),
                FlatStyle = FlatStyle.Flat,
                BackColor = Color.FromArgb(71, 85, 105),
                ForeColor = Color.White
            };
            btnReconnect.FlatAppearance.BorderSize = 0;
            btnReconnect.Click += (_, _) => _biometric.RequestReconnect();

            var btnHide = new Button
            {
                Text = "Ocultar en segundo plano",
                Location = new Point(14, 448),
                Size = new Size(268, 30),
                FlatStyle = FlatStyle.Flat,
                BackColor = Color.FromArgb(226, 232, 240),
                ForeColor = Color.FromArgb(30, 41, 59)
            };
            btnHide.FlatAppearance.BorderSize = 0;
            btnHide.Click += (_, _) => HideToTray();

            var btnTestGreen = new Button
            {
                Text = "LED Verde",
                Location = new Point(14, 484),
                Size = new Size(86, 28),
                FlatStyle = FlatStyle.Flat,
                BackColor = Color.FromArgb(22, 163, 74),
                ForeColor = Color.White,
                Font = new Font("Segoe UI", 8.5f, FontStyle.Bold)
            };
            btnTestGreen.FlatAppearance.BorderSize = 0;
            btnTestGreen.Click += (_, _) => _biometric.QueueLedTest("green");

            var btnTestRed = new Button
            {
                Text = "LED Rojo",
                Location = new Point(105, 484),
                Size = new Size(86, 28),
                FlatStyle = FlatStyle.Flat,
                BackColor = Color.FromArgb(220, 38, 38),
                ForeColor = Color.White,
                Font = new Font("Segoe UI", 8.5f, FontStyle.Bold)
            };
            btnTestRed.FlatAppearance.BorderSize = 0;
            btnTestRed.Click += (_, _) => _biometric.QueueLedTest("red");

            var btnTestBeep = new Button
            {
                Text = "Pitido",
                Location = new Point(196, 484),
                Size = new Size(86, 28),
                FlatStyle = FlatStyle.Flat,
                BackColor = Color.FromArgb(51, 65, 85),
                ForeColor = Color.White,
                Font = new Font("Segoe UI", 8.5f, FontStyle.Bold)
            };
            btnTestBeep.FlatAppearance.BorderSize = 0;
            btnTestBeep.Click += (_, _) => _biometric.QueueLedTest("beep");

            leftPanel.Controls.AddRange(new Control[]
            {
                lblSecStatus, _lblReaderStatus, _lblModeStatus, _lblTemplatesCount,
                _lblBridgeStatus, _picFingerprint, _chkAutoStart, btnReload, btnReconnect, btnHide,
                btnTestGreen, btnTestRed, btnTestBeep
            });

            // Panel derecho: Historial en vivo de asistencias y eventos
            var rightPanel = new Panel
            {
                Dock = DockStyle.Fill,
                Padding = new Padding(14)
            };

            var lblLogTitle = new Label
            {
                Text = "ACTIVIDAD RECIENTE (ASISTENCIA Y REGISTROS)",
                Font = new Font("Segoe UI", 9f, FontStyle.Bold),
                ForeColor = Color.FromArgb(90, 100, 115),
                Dock = DockStyle.Top,
                Height = 26
            };

            _gridLogs = new DataGridView
            {
                Dock = DockStyle.Fill,
                ReadOnly = true,
                AllowUserToAddRows = false,
                AllowUserToDeleteRows = false,
                RowHeadersVisible = false,
                SelectionMode = DataGridViewSelectionMode.FullRowSelect,
                AutoSizeColumnsMode = DataGridViewAutoSizeColumnsMode.Fill,
                BackgroundColor = Color.White,
                BorderStyle = BorderStyle.FixedSingle
            };

            _gridLogs.Columns.Add(new DataGridViewTextBoxColumn { Name = "Hora", HeaderText = "Hora", FillWeight = 18 });
            _gridLogs.Columns.Add(new DataGridViewTextBoxColumn { Name = "Tipo", HeaderText = "Evento", FillWeight = 18 });
            _gridLogs.Columns.Add(new DataGridViewTextBoxColumn { Name = "Usuario", HeaderText = "Usuario", FillWeight = 26 });
            _gridLogs.Columns.Add(new DataGridViewTextBoxColumn { Name = "Detalle", HeaderText = "Detalle", FillWeight = 38 });

            rightPanel.Controls.Add(_gridLogs);
            rightPanel.Controls.Add(lblLogTitle);

            Controls.Add(rightPanel);
            Controls.Add(leftPanel);
            Controls.Add(header);
        }

        private void SetupTrayIcon()
        {
            var menu = new ContextMenuStrip();

            _trayStatusItem = new ToolStripMenuItem("Lector: Iniciando...") { Enabled = false };
            menu.Items.Add(_trayStatusItem);
            menu.Items.Add(new ToolStripSeparator());

            var openItem = new ToolStripMenuItem("Abrir monitor Solara", null, (_, _) => RestoreFromTray());
            openItem.Font = new Font(openItem.Font, FontStyle.Bold);
            menu.Items.Add(openItem);

            menu.Items.Add(new ToolStripMenuItem("Recargar huellas de BD", null, (_, _) => _biometric.RequestTemplateReload()));
            menu.Items.Add(new ToolStripMenuItem("Reconectar lector USB", null, (_, _) => _biometric.RequestReconnect()));
            menu.Items.Add(new ToolStripMenuItem("Configurar servidor MySQL...", null, (_, _) => ShowServerConfigDialog()));
            menu.Items.Add(new ToolStripSeparator());

            _trayAutoStartItem = new ToolStripMenuItem("Iniciar automáticamente con Windows")
            {
                CheckOnClick = true,
                Checked = StartupManager.IsAutoStartEnabled()
            };
            _trayAutoStartItem.Click += (_, _) => ToggleAutoStart(_trayAutoStartItem.Checked);
            menu.Items.Add(_trayAutoStartItem);

            menu.Items.Add(new ToolStripSeparator());
            menu.Items.Add(new ToolStripMenuItem("Salir", null, (_, _) =>
            {
                _forceExit = true;
                Close();
            }));

            _trayIcon = new NotifyIcon
            {
                Text = "Solara Biométrico — Esperando huella",
                Icon = Icon ?? SystemIcons.Application,
                ContextMenuStrip = menu,
                Visible = true
            };
            _trayIcon.DoubleClick += (_, _) => RestoreFromTray();
        }

        private void ToggleAutoStart(bool enable)
        {
            if (StartupManager.SetAutoStart(enable, out string err))
            {
                if (_chkAutoStart.Checked != enable) _chkAutoStart.Checked = enable;
                if (_trayAutoStartItem != null && _trayAutoStartItem.Checked != enable)
                    _trayAutoStartItem.Checked = enable;
            }
            else
            {
                MessageBox.Show($"No se pudo actualizar el inicio automático: {err}", "Solara Biométrico",
                    MessageBoxButtons.OK, MessageBoxIcon.Warning);
            }
        }

        private void UpdateBridgeStatusUi()
        {
            if (InvokeRequired)
            {
                BeginInvoke(new Action(UpdateBridgeStatusUi));
                return;
            }

            if (_bridge.IsListening)
            {
                _lblBridgeStatus.Text = $"API Web local: Activa ({_bridge.ListenUrl})";
                _lblBridgeStatus.ForeColor = Color.FromArgb(22, 163, 74);
            }
            else
            {
                _lblBridgeStatus.Text = $"API Web local: Error ({_bridge.LastError})";
                _lblBridgeStatus.ForeColor = Color.Crimson;
            }
        }

        private void Biometric_OnStatusChanged(string message, bool connected, int templatesCount, BiometricMode mode)
        {
            if (!IsHandleCreated) return;
            BeginInvoke(new Action(() =>
            {
                _lblReaderStatus.Text = $"Lector: {message}";
                _lblReaderStatus.ForeColor = connected ? Color.FromArgb(22, 163, 74) : Color.DarkOrange;

                _lblModeStatus.Text = mode == BiometricMode.Enrollment
                    ? "Modo actual: REGISTRO WEB (capturando huella)"
                    : "Modo actual: Asistencia automática";
                _lblModeStatus.ForeColor = mode == BiometricMode.Enrollment
                    ? Color.FromArgb(217, 119, 6)
                    : Color.FromArgb(30, 90, 180);

                _lblTemplatesCount.Text = $"Huellas activas cargadas: {templatesCount}";

                if (_trayStatusItem != null)
                {
                    _trayStatusItem.Text = connected
                        ? $"Lector conectado ({templatesCount} huellas)"
                        : "Lector desconectado (reintentando...)";
                }

                if (_trayIcon != null)
                {
                    string trayText = connected
                        ? $"Solara Biométrico — Activo ({templatesCount} huellas)"
                        : "Solara Biométrico — Esperando lector USB";
                    _trayIcon.Text = trayText.Length > 63 ? trayText.Substring(0, 63) : trayText;
                }
            }));
        }

        private void Biometric_OnFingerprintImageCaptured(byte[] bmpBytes)
        {
            if (!IsHandleCreated) return;
            BeginInvoke(new Action(() =>
            {
                try
                {
                    using var ms = new MemoryStream(bmpBytes);
                    using var img = Image.FromStream(ms);
                    var old = _picFingerprint.Image;
                    _picFingerprint.Image = new Bitmap(img);
                    old?.Dispose();
                }
                catch { }
            }));
        }

        private void Biometric_OnBiometricEvent(BiometricEventLog evt)
        {
            if (!IsHandleCreated) return;
            BeginInvoke(new Action(() =>
            {
                AddLogRow(evt);

                if (!_config.EnablePopupNotifications)
                    return;

                switch (evt.Type)
                {
                    case "ENTRADA":
                        ToastNotificationForm.ShowToast(
                            "ENTRADA REGISTRADA",
                            evt.UserName,
                            $"{evt.Message} (Código: {evt.UserCodigo})",
                            Color.FromArgb(34, 197, 94));
                        break;

                    case "SALIDA":
                        ToastNotificationForm.ShowToast(
                            "SALIDA REGISTRADA",
                            evt.UserName,
                            $"{evt.Message} (Código: {evt.UserCodigo})",
                            Color.FromArgb(59, 130, 246));
                        break;

                    case "COOLDOWN":
                        ToastNotificationForm.ShowToast(
                            "YA REGISTRADO",
                            evt.UserName,
                            evt.Message,
                            Color.FromArgb(245, 158, 11));
                        break;

                    case "UNKNOWN":
                        ToastNotificationForm.ShowToast(
                            "HUELLA NO RECONOCIDA",
                            "Usuario no identificado",
                            evt.Message,
                            Color.FromArgb(239, 68, 68));
                        break;
                }
            }));
        }

        private void AddLogRow(BiometricEventLog evt)
        {
            _gridLogs.Rows.Insert(0,
                evt.Timestamp.ToString("HH:mm:ss"),
                evt.Type,
                string.IsNullOrWhiteSpace(evt.UserName) ? "-" : $"{evt.UserName} ({evt.UserCodigo})",
                evt.Message);

            while (_gridLogs.Rows.Count > 100)
                _gridLogs.Rows.RemoveAt(_gridLogs.Rows.Count - 1);
        }

        private void HideToTray()
        {
            Hide();
            ShowInTaskbar = false;
            _trayIcon?.ShowBalloonTip(
                2500,
                "Solara Biométrico sigue activo",
                "El lector continúa esperando huellas en segundo plano.",
                ToolTipIcon.Info);
        }

        private void RestoreFromTray()
        {
            ShowInTaskbar = true;
            Show();
            WindowState = FormWindowState.Normal;
            Activate();
        }

        private void Form1_Resize(object? sender, EventArgs e)
        {
            if (WindowState == FormWindowState.Minimized)
            {
                HideToTray();
            }
        }

        private void Form1_FormClosing(object? sender, FormClosingEventArgs e)
        {
            if (!_forceExit && e.CloseReason == CloseReason.UserClosing)
            {
                e.Cancel = true;
                HideToTray();
            }
        }

        private void ShowServerConfigDialog()
        {
            using var dlg = new Form
            {
                Text = "Configurar conexión al servidor Solara (MySQL)",
                Size = new Size(410, 310),
                FormBorderStyle = FormBorderStyle.FixedDialog,
                StartPosition = FormStartPosition.CenterScreen,
                MaximizeBox = false,
                MinimizeBox = false
            };

            var lblHost = new Label { Text = "IP / Host Servidor MySQL:", Location = new Point(16, 18), AutoSize = true };
            var txtHost = new TextBox { Text = _config.DbServer, Location = new Point(175, 15), Width = 200 };

            var lblPort = new Label { Text = "Puerto MySQL:", Location = new Point(16, 52), AutoSize = true };
            var numPort = new NumericUpDown { Minimum = 1, Maximum = 65535, Value = Math.Clamp(_config.DbPort, 1, 65535), Location = new Point(175, 49), Width = 100 };

            var lblDb = new Label { Text = "Base de datos:", Location = new Point(16, 86), AutoSize = true };
            var txtDb = new TextBox { Text = _config.DbName, Location = new Point(175, 83), Width = 200 };

            var lblUser = new Label { Text = "Usuario MySQL:", Location = new Point(16, 120), AutoSize = true };
            var txtUser = new TextBox { Text = _config.DbUser, Location = new Point(175, 117), Width = 200 };

            var lblPass = new Label { Text = "Contraseña MySQL:", Location = new Point(16, 154), AutoSize = true };
            var txtPass = new TextBox { Text = _config.DbPassword, Location = new Point(175, 151), Width = 200, UseSystemPasswordChar = true };

            var lblHint = new Label
            {
                Text = "Los demás parámetros (puerto del puente, llave, cooldown)\nse sincronizan automáticamente desde Configuraciones en Solara Web.",
                Location = new Point(16, 188),
                Size = new Size(365, 34),
                ForeColor = Color.DimGray,
                Font = new Font("Segoe UI", 8f)
            };

            var btnSave = new Button
            {
                Text = "Probar y Guardar",
                Location = new Point(175, 228),
                Size = new Size(125, 30),
                BackColor = Color.FromArgb(37, 99, 235),
                ForeColor = Color.White,
                FlatStyle = FlatStyle.Flat
            };
            btnSave.FlatAppearance.BorderSize = 0;

            var btnCancel = new Button { Text = "Cancelar", Location = new Point(306, 228), Size = new Size(70, 30) };
            btnCancel.Click += (_, _) => dlg.Close();

            btnSave.Click += (_, _) =>
            {
                var prevHost = _config.DbServer;
                var prevPort = _config.DbPort;
                var prevDb = _config.DbName;
                var prevUser = _config.DbUser;
                var prevPass = _config.DbPassword;

                _config.DbServer = txtHost.Text.Trim();
                _config.DbPort = (int)numPort.Value;
                _config.DbName = txtDb.Text.Trim();
                _config.DbUser = txtUser.Text.Trim();
                _config.DbPassword = txtPass.Text;

                if (_db.TestConnection(out string err))
                {
                    _config.Save();
                    var (_, restartBridge) = _db.SyncRemoteConfigFromDb(_config);
                    if (restartBridge)
                    {
                        _bridge.Restart();
                        UpdateBridgeStatusUi();
                    }
                    _biometric.RequestTemplateReload();
                    _biometric.ForceHeartbeat();
                    MessageBox.Show("Conexión exitosa con el servidor MySQL. Configuración sincronizada.",
                        "Solara Biométrico", MessageBoxButtons.OK, MessageBoxIcon.Information);
                    dlg.Close();
                }
                else
                {
                    _config.DbServer = prevHost;
                    _config.DbPort = prevPort;
                    _config.DbName = prevDb;
                    _config.DbUser = prevUser;
                    _config.DbPassword = prevPass;
                    MessageBox.Show($"No se pudo conectar al servidor MySQL:\n{err}",
                        "Error de conexión", MessageBoxButtons.OK, MessageBoxIcon.Error);
                }
            };

            dlg.Controls.AddRange(new Control[]
            {
                lblHost, txtHost, lblPort, numPort, lblDb, txtDb,
                lblUser, txtUser, lblPass, txtPass, lblHint, btnSave, btnCancel
            });
            dlg.ShowDialog(this);
        }

        private void CleanupServices()
        {
            if (_usbNotifyHandle != IntPtr.Zero)
            {
                UsbDeviceWatcher.UnregisterUsbNotification(_usbNotifyHandle);
                _usbNotifyHandle = IntPtr.Zero;
            }
            try { _bridge?.Dispose(); } catch { }
            try { _biometric?.Dispose(); } catch { }
            if (_trayIcon != null)
            {
                _trayIcon.Visible = false;
                _trayIcon.Dispose();
                _trayIcon = null;
            }
        }
    }
}
