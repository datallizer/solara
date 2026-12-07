using System;
using System.IO;
using System.Linq;
using System.Net;
using System.Text;
using System.Text.Json;
using System.Threading;
using System.Threading.Tasks;

namespace SolaraEnrollApp.Services
{
    public class LocalBridgeServer : IDisposable
    {
        private readonly BiometricService _biometric;
        private readonly AppConfig _config;
        private readonly object _lifecycleLock = new object();
        private int _port;
        private HttpListener? _listener;
        private CancellationTokenSource? _cts;

        private static readonly JsonSerializerOptions JsonOptions = new JsonSerializerOptions
        {
            PropertyNamingPolicy = JsonNamingPolicy.CamelCase
        };

        public bool IsListening { get; private set; }
        public bool IsLanListening { get; private set; }
        public int ActivePort => _port;
        public string ListenUrl => IsLanListening
            ? $"http://{AppConfig.GetLocalLanIp()}:{_port}/ (LAN)"
            : $"http://127.0.0.1:{_port}/";
        public string LastError { get; private set; } = "";

        public LocalBridgeServer(BiometricService biometric, AppConfig config)
        {
            _biometric = biometric;
            _config = config;
            _port = config.BridgePort;
        }

        public void Restart()
        {
            lock (_lifecycleLock)
            {
                Stop();
                _port = _config.BridgePort;
                Start();
            }
        }

        public void Start()
        {
            lock (_lifecycleLock)
            {
                if (IsListening) return;
                _port = _config.BridgePort;
                IsLanListening = false;

                // 1) Si ListenOnLan está habilitado, intentar escuchar en todas las interfaces (http://+:PORT/)
                if (_config.ListenOnLan)
                {
                    try
                    {
                        _cts = new CancellationTokenSource();
                        _listener = new HttpListener();
                        _listener.Prefixes.Add($"http://+:{_port}/");
                        _listener.Start();
                        IsListening = true;
                        IsLanListening = true;
                        LastError = "";
                        Task.Run(() => ListenLoopAsync(_cts.Token));
                        return;
                    }
                    catch (Exception lanEx)
                    {
                        LastError = $"Solo local (ejecuta el .bat como Admin para abrir LAN: {lanEx.Message})";
                        try { _listener?.Close(); } catch { }
                        _listener = null;
                    }
                }

                // 2) Fallback seguro en localhost / 127.0.0.1
                try
                {
                    _cts = new CancellationTokenSource();
                    _listener = new HttpListener();
                    _listener.Prefixes.Add($"http://127.0.0.1:{_port}/");
                    _listener.Prefixes.Add($"http://localhost:{_port}/");
                    _listener.Start();
                    IsListening = true;
                    IsLanListening = false;
                    Task.Run(() => ListenLoopAsync(_cts.Token));
                }
                catch (Exception ex)
                {
                    IsListening = false;
                    IsLanListening = false;
                    LastError = ex.Message;

                    try
                    {
                        _listener?.Close();
                        _listener = new HttpListener();
                        _listener.Prefixes.Add($"http://127.0.0.1:{_port}/");
                        _listener.Start();
                        IsListening = true;
                        IsLanListening = false;
                        Task.Run(() => ListenLoopAsync(_cts!.Token));
                    }
                    catch (Exception ex2)
                    {
                        IsListening = false;
                        IsLanListening = false;
                        LastError = ex2.Message;
                    }
                }
            }
        }

        public void Stop()
        {
            IsListening = false;
            IsLanListening = false;
            try { _cts?.Cancel(); } catch { }
            try { _listener?.Stop(); } catch { }
            try { _listener?.Close(); } catch { }
            _listener = null;
        }

        private async Task ListenLoopAsync(CancellationToken ct)
        {
            while (!ct.IsCancellationRequested && _listener != null && _listener.IsListening)
            {
                try
                {
                    var ctx = await _listener.GetContextAsync();
                    _ = Task.Run(() => HandleRequestAsync(ctx), ct);
                }
                catch (HttpListenerException) { break; }
                catch (ObjectDisposedException) { break; }
                catch { }
            }
        }

        private bool IsOriginAllowed(string? origin)
        {
            if (string.IsNullOrWhiteSpace(origin))
                return true; // Llamadas directas sin Origin (ej. diagnóstico local)

            if (_config.AllowedOrigins != null && _config.AllowedOrigins.Any(o =>
                string.Equals(o.TrimEnd('/'), origin.TrimEnd('/'), StringComparison.OrdinalIgnoreCase)))
            {
                return true;
            }

            if (!Uri.TryCreate(origin, UriKind.Absolute, out var uri))
                return false;

            if (uri.Scheme != Uri.UriSchemeHttp && uri.Scheme != Uri.UriSchemeHttps)
                return false;

            string host = uri.Host;
            if (host.Equals("localhost", StringComparison.OrdinalIgnoreCase) || host == "127.0.0.1")
                return true;

            if (_config.AllowLanOrigins && IPAddress.TryParse(host, out var ip))
            {
                byte[] b = ip.GetAddressBytes();
                if (b.Length == 4)
                {
                    // Redes privadas RFC-1918: 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16
                    if (b[0] == 10) return true;
                    if (b[0] == 172 && b[1] >= 16 && b[1] <= 31) return true;
                    if (b[0] == 192 && b[1] == 168) return true;
                }
            }

            return false;
        }

        private bool IsApiKeyValid(HttpListenerRequest req)
        {
            string expected = _config.BridgeApiKey ?? "";
            if (string.IsNullOrEmpty(expected))
                return true;

            string? provided = req.Headers["X-Solara-Key"];
            return !string.IsNullOrEmpty(provided) && string.Equals(provided, expected, StringComparison.Ordinal);
        }

        private async Task HandleRequestAsync(HttpListenerContext ctx)
        {
            var req = ctx.Request;
            var res = ctx.Response;

            string? origin = req.Headers["Origin"];
            bool originAllowed = IsOriginAllowed(origin);

            if (originAllowed && !string.IsNullOrWhiteSpace(origin))
            {
                res.Headers["Access-Control-Allow-Origin"] = origin;
                res.Headers["Vary"] = "Origin";
            }
            res.Headers["Access-Control-Allow-Methods"] = "GET, POST, OPTIONS";
            res.Headers["Access-Control-Allow-Headers"] = "Content-Type, Accept, X-Solara-Key";
            res.Headers["Access-Control-Allow-Private-Network"] = "true";
            res.Headers["Cache-Control"] = "no-store";

            if (req.HttpMethod.Equals("OPTIONS", StringComparison.OrdinalIgnoreCase))
            {
                res.StatusCode = originAllowed ? 204 : 403;
                res.Close();
                return;
            }

            if (!originAllowed)
            {
                await WriteJsonAsync(res, 403, new { ok = false, error = "Origen no permitido por el agente biométrico." });
                return;
            }

            string path = (req.Url?.AbsolutePath ?? "/").TrimEnd('/').ToLowerInvariant();
            if (string.IsNullOrEmpty(path)) path = "/";

            try
            {
                // /api/status permite comprobar conectividad; el resto exige X-Solara-Key
                if (path == "/api/status" && req.HttpMethod == "GET")
                {
                    await WriteJsonAsync(res, 200, new
                    {
                        ok = true,
                        deviceConnected = _biometric.DeviceConnected,
                        deviceMessage = _biometric.DeviceStatusMessage,
                        mode = _biometric.CurrentMode.ToString().ToLowerInvariant(),
                        loadedTemplates = _biometric.LoadedTemplatesCount,
                        lastAcquireRet = _biometric.LastAcquireRet,
                        acquirePollCount = _biometric.AcquirePollCount,
                        lastFingerDetectedAt = _biometric.LastFingerDetectedAt,
                        version = "2.2"
                    });
                    return;
                }

                if (!IsApiKeyValid(req))
                {
                    await WriteJsonAsync(res, 403, new { ok = false, error = "Llave de autorización biométrica (X-Solara-Key) inválida o ausente." });
                    return;
                }

                if (path == "/api/enroll/start" && req.HttpMethod == "POST")
                {
                    string userName = "";
                    try
                    {
                        using var reader = new StreamReader(req.InputStream, req.ContentEncoding ?? Encoding.UTF8);
                        string body = await reader.ReadToEndAsync();
                        if (!string.IsNullOrWhiteSpace(body))
                        {
                            using var doc = JsonDocument.Parse(body);
                            if (doc.RootElement.TryGetProperty("userName", out var prop))
                                userName = prop.GetString() ?? "";
                        }
                    }
                    catch { }

                    var snap = _biometric.StartEnrollment(userName);
                    await WriteJsonAsync(res, 200, new { ok = true, enrollment = snap });
                    return;
                }

                if (path == "/api/enroll/status" && req.HttpMethod == "GET")
                {
                    var snap = _biometric.GetEnrollmentSnapshot();
                    await WriteJsonAsync(res, 200, new { ok = true, enrollment = snap });
                    return;
                }

                if (path == "/api/enroll/confirm" && req.HttpMethod == "POST")
                {
                    var snap = _biometric.ConfirmEnrollmentStep();
                    await WriteJsonAsync(res, 200, new { ok = true, enrollment = snap });
                    return;
                }

                if (path == "/api/enroll/retry" && req.HttpMethod == "POST")
                {
                    var snap = _biometric.RetryEnrollmentStep();
                    await WriteJsonAsync(res, 200, new { ok = true, enrollment = snap });
                    return;
                }

                if (path == "/api/enroll/cancel" && req.HttpMethod == "POST")
                {
                    _biometric.CancelEnrollment();
                    await WriteJsonAsync(res, 200, new { ok = true, message = "Registro cancelado" });
                    return;
                }

                if (path == "/api/reload" && req.HttpMethod == "POST")
                {
                    _biometric.RequestTemplateReload();
                    await WriteJsonAsync(res, 200, new { ok = true, message = "Recarga de huellas solicitada" });
                    return;
                }

                if (path == "/api/recent" && req.HttpMethod == "GET")
                {
                    var events = _biometric.GetRecentEvents(15);
                    await WriteJsonAsync(res, 200, new { ok = true, events });
                    return;
                }

                await WriteJsonAsync(res, 404, new { ok = false, error = "Ruta no encontrada" });
            }
            catch (Exception ex)
            {
                await WriteJsonAsync(res, 500, new { ok = false, error = ex.Message });
            }
        }

        private static async Task WriteJsonAsync(HttpListenerResponse res, int statusCode, object payload)
        {
            try
            {
                string json = JsonSerializer.Serialize(payload, JsonOptions);
                byte[] buffer = Encoding.UTF8.GetBytes(json);
                res.StatusCode = statusCode;
                res.ContentType = "application/json; charset=utf-8";
                res.ContentLength64 = buffer.Length;
                await res.OutputStream.WriteAsync(buffer, 0, buffer.Length);
                res.OutputStream.Close();
            }
            catch { }
        }

        public void Dispose()
        {
            Stop();
        }
    }
}
