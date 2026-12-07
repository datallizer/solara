using System;
using System.Collections.Generic;
using System.Linq;
using System.Text.Json;
using MySql.Data.MySqlClient;

namespace SolaraEnrollApp.Services
{
    public class UserFingerprintRecord
    {
        public int Id { get; set; }
        public int Codigo { get; set; }
        public string NombreCompleto { get; set; } = "";
        public int Rol { get; set; }
        public byte[]? Huella { get; set; }
        public byte[]? Huella2 { get; set; }
        public byte[]? Huella3 { get; set; }
    }

    public class AttendanceResult
    {
        public bool Success { get; set; }
        public string ActionType { get; set; } = ""; // "ENTRADA" | "SALIDA" | "ERROR"
        public string UserName { get; set; } = "";
        public int UserCodigo { get; set; }
        public string Fecha { get; set; } = "";
        public string Hora { get; set; } = "";
        public string Message { get; set; } = "";
    }

    public class DatabaseService
    {
        private readonly AppConfig _config;

        public DatabaseService(AppConfig config)
        {
            _config = config;
        }

        public List<UserFingerprintRecord> LoadActiveUserFingerprints()
        {
            var list = new List<UserFingerprintRecord>();
            using var conn = new MySqlConnection(_config.GetConnectionString());
            conn.Open();

            const string sql = @"
                SELECT id, codigo, nombre, apellidop, apellidom, rol, huella, huella2, huella3
                FROM usuarios
                WHERE estatus = 1
                  AND (huella IS NOT NULL OR huella2 IS NOT NULL OR huella3 IS NOT NULL)";

            using var cmd = new MySqlCommand(sql, conn);
            using var reader = cmd.ExecuteReader();
            while (reader.Read())
            {
                string nombre = reader["nombre"]?.ToString()?.Trim() ?? "";
                string apellidop = reader["apellidop"]?.ToString()?.Trim() ?? "";
                string apellidom = reader["apellidom"]?.ToString()?.Trim() ?? "";
                string fullName = string.Join(" ", new[] { nombre, apellidop, apellidom }.Where(s => !string.IsNullOrWhiteSpace(s)));

                list.Add(new UserFingerprintRecord
                {
                    Id = Convert.ToInt32(reader["id"]),
                    Codigo = Convert.ToInt32(reader["codigo"]),
                    NombreCompleto = fullName,
                    Rol = Convert.ToInt32(reader["rol"]),
                    Huella = reader.IsDBNull(reader.GetOrdinal("huella")) ? null : (byte[])reader["huella"],
                    Huella2 = reader.IsDBNull(reader.GetOrdinal("huella2")) ? null : (byte[])reader["huella2"],
                    Huella3 = reader.IsDBNull(reader.GetOrdinal("huella3")) ? null : (byte[])reader["huella3"]
                });
            }

            return list;
        }

        /// <summary>
        /// Registra la entrada o salida en la tabla `asistencia` exactamente con el esquema de Solara:
        /// - Si no hay un registro abierto hoy (salida IS NULL), inserta una ENTRADA.
        /// - Si ya existe un registro abierto hoy (salida IS NULL), actualiza su SALIDA.
        /// </summary>
        public AttendanceResult RegisterAttendance(UserFingerprintRecord user)
        {
            var now = DateTime.Now;
            string fecha = now.ToString("yyyy-MM-dd");
            string hora = now.ToString("HH:mm");

            try
            {
                using var conn = new MySqlConnection(_config.GetConnectionString());
                conn.Open();

                // Verificar que el usuario siga activo en BD
                using (var checkUser = new MySqlCommand("SELECT estatus FROM usuarios WHERE id = @id LIMIT 1", conn))
                {
                    checkUser.Parameters.AddWithValue("@id", user.Id);
                    object? statusObj = checkUser.ExecuteScalar();
                    if (statusObj == null || Convert.ToInt32(statusObj) != 1)
                    {
                        return new AttendanceResult
                        {
                            Success = false,
                            ActionType = "ERROR",
                            UserName = user.NombreCompleto,
                            UserCodigo = user.Codigo,
                            Fecha = fecha,
                            Hora = hora,
                            Message = "El usuario está inactivo en el sistema."
                        };
                    }
                }

                // Buscar un registro abierto del día actual (salida IS NULL)
                int? openAttendanceId = null;
                string? openEntrada = null;
                const string findOpenSql = @"
                    SELECT id, entrada
                    FROM asistencia
                    WHERE idcodigo = @idcodigo
                      AND fecha = @fecha
                      AND salida IS NULL
                    ORDER BY id DESC
                    LIMIT 1";

                using (var findCmd = new MySqlCommand(findOpenSql, conn))
                {
                    findCmd.Parameters.AddWithValue("@idcodigo", user.Codigo);
                    findCmd.Parameters.AddWithValue("@fecha", fecha);
                    using var rdr = findCmd.ExecuteReader();
                    if (rdr.Read())
                    {
                        openAttendanceId = Convert.ToInt32(rdr["id"]);
                        openEntrada = rdr["entrada"]?.ToString();
                    }
                }

                if (openAttendanceId.HasValue)
                {
                    const string updateSql = "UPDATE asistencia SET salida = @salida WHERE id = @id";
                    using var updCmd = new MySqlCommand(updateSql, conn);
                    updCmd.Parameters.AddWithValue("@salida", hora);
                    updCmd.Parameters.AddWithValue("@id", openAttendanceId.Value);
                    updCmd.ExecuteNonQuery();

                    return new AttendanceResult
                    {
                        Success = true,
                        ActionType = "SALIDA",
                        UserName = user.NombreCompleto,
                        UserCodigo = user.Codigo,
                        Fecha = fecha,
                        Hora = hora,
                        Message = $"Salida registrada a las {hora} (Entrada: {openEntrada})"
                    };
                }
                else
                {
                    const string insertSql = @"
                        INSERT INTO asistencia (idcodigo, entrada, fecha, estatus)
                        VALUES (@idcodigo, @entrada, @fecha, 0)";
                    using var insCmd = new MySqlCommand(insertSql, conn);
                    insCmd.Parameters.AddWithValue("@idcodigo", user.Codigo);
                    insCmd.Parameters.AddWithValue("@entrada", hora);
                    insCmd.Parameters.AddWithValue("@fecha", fecha);
                    insCmd.ExecuteNonQuery();

                    return new AttendanceResult
                    {
                        Success = true,
                        ActionType = "ENTRADA",
                        UserName = user.NombreCompleto,
                        UserCodigo = user.Codigo,
                        Fecha = fecha,
                        Hora = hora,
                        Message = $"Entrada registrada a las {hora}"
                    };
                }
            }
            catch (Exception ex)
            {
                return new AttendanceResult
                {
                    Success = false,
                    ActionType = "ERROR",
                    UserName = user.NombreCompleto,
                    UserCodigo = user.Codigo,
                    Fecha = fecha,
                    Hora = hora,
                    Message = $"Error de base de datos: {ex.Message}"
                };
            }
        }

        /// <summary>
        /// Reporta el estado en vivo del lector biométrico a `configuracion_sistema` (clave `biometrico_estado`)
        /// usando NOW() del servidor MySQL para evitar desfasamientos de reloj entre PCs de la red local.
        /// </summary>
        public void UpsertBiometricHeartbeat(
            bool connected,
            string mode,
            string statusMessage,
            int templatesCount,
            int bridgePort = 5005,
            bool lanListening = false)
        {
            try
            {
                string safeMsg = (statusMessage ?? "").Trim();
                if (safeMsg.Length > 75)
                    safeMsg = safeMsg.Substring(0, 75);

                string payloadJson = JsonSerializer.Serialize(new
                {
                    connected,
                    mode = mode ?? "Attendance",
                    templates = templatesCount,
                    host = Environment.MachineName,
                    lanIp = AppConfig.GetLocalLanIp(),
                    port = bridgePort,
                    lanListening,
                    msg = safeMsg
                });

                if (payloadJson.Length > 255)
                {
                    // Re-serializar recortando msg para nunca truncar JSON
                    payloadJson = JsonSerializer.Serialize(new
                    {
                        connected,
                        mode = mode ?? "Attendance",
                        templates = templatesCount,
                        host = Environment.MachineName,
                        lanIp = AppConfig.GetLocalLanIp(),
                        port = bridgePort,
                        lanListening,
                        msg = ""
                    });
                }

                using var conn = new MySqlConnection(_config.GetConnectionString());
                conn.Open();

                const string sql = @"
                    INSERT INTO configuracion_sistema (clave, valor, updated_at)
                    VALUES ('biometrico_estado', @valor, NOW())
                    ON DUPLICATE KEY UPDATE valor = VALUES(valor), updated_at = NOW()";

                using var cmd = new MySqlCommand(sql, conn);
                cmd.CommandTimeout = 5;
                cmd.Parameters.AddWithValue("@valor", payloadJson);
                cmd.ExecuteNonQuery();
            }
            catch
            {
                // Nunca interrumpir el lector USB si hay un corte momentáneo de red/MySQL
            }
        }

        /// <summary>
        /// Sincroniza en caliente los parámetros configurados desde `configuraciones.php` (tabla `configuracion_sistema`).
        /// Devuelve (configChanged, bridgeRestartRequired).
        /// </summary>
        public (bool configChanged, bool bridgeRestartRequired) SyncRemoteConfigFromDb(AppConfig cfg)
        {
            bool changed = false;
            bool bridgeRestart = false;

            try
            {
                using var conn = new MySqlConnection(_config.GetConnectionString());
                conn.Open();

                const string sql = "SELECT clave, valor FROM configuracion_sistema WHERE clave LIKE 'biometrico_%' AND clave <> 'biometrico_estado'";
                using var cmd = new MySqlCommand(sql, conn);
                cmd.CommandTimeout = 5;
                using var rdr = cmd.ExecuteReader();

                var map = new Dictionary<string, string>(StringComparer.OrdinalIgnoreCase);
                while (rdr.Read())
                {
                    string k = rdr["clave"]?.ToString() ?? "";
                    string v = rdr["valor"]?.ToString() ?? "";
                    if (!string.IsNullOrEmpty(k))
                        map[k] = v.Trim();
                }

                if (map.TryGetValue("biometrico_bridge_port", out var sPort) &&
                    int.TryParse(sPort, out int newPort) && newPort >= 1024 && newPort <= 65535 &&
                    newPort != cfg.BridgePort)
                {
                    cfg.BridgePort = newPort;
                    changed = true;
                    bridgeRestart = true;
                }

                if (map.TryGetValue("biometrico_bridge_lan_enabled", out var sLan))
                {
                    bool newLan = sLan == "1" || sLan.Equals("true", StringComparison.OrdinalIgnoreCase);
                    if (newLan != cfg.ListenOnLan)
                    {
                        cfg.ListenOnLan = newLan;
                        changed = true;
                        bridgeRestart = true;
                    }
                }

                if (map.TryGetValue("biometrico_bridge_api_key", out var sKey) &&
                    sKey.Length >= 8 && sKey != cfg.BridgeApiKey)
                {
                    cfg.BridgeApiKey = sKey;
                    changed = true;
                }

                if (map.TryGetValue("biometrico_allowed_origins", out var sOrigins))
                {
                    var newOrigins = sOrigins.Split(',', StringSplitOptions.RemoveEmptyEntries | StringSplitOptions.TrimEntries);
                    if (!newOrigins.SequenceEqual(cfg.AllowedOrigins ?? Array.Empty<string>(), StringComparer.OrdinalIgnoreCase))
                    {
                        cfg.AllowedOrigins = newOrigins;
                        changed = true;
                    }
                }

                if (map.TryGetValue("biometrico_cooldown_segundos", out var sCool) &&
                    int.TryParse(sCool, out int newCool) && newCool >= 5 && newCool <= 3600 &&
                    newCool != cfg.CooldownSeconds)
                {
                    cfg.CooldownSeconds = newCool;
                    changed = true;
                }

                if (map.TryGetValue("biometrico_template_refresh_segundos", out var sRef) &&
                    int.TryParse(sRef, out int newRef) && newRef >= 15 && newRef <= 3600 &&
                    newRef != cfg.TemplateRefreshSeconds)
                {
                    cfg.TemplateRefreshSeconds = newRef;
                    changed = true;
                }

                if (map.TryGetValue("biometrico_min_match_score", out var sScore) &&
                    int.TryParse(sScore, out int newScore) && newScore >= 25 && newScore <= 100 &&
                    newScore != cfg.MinMatchScore)
                {
                    cfg.MinMatchScore = newScore;
                    changed = true;
                }

                if (map.TryGetValue("biometrico_enable_sound", out var sSound))
                {
                    bool newSound = sSound == "1" || sSound.Equals("true", StringComparison.OrdinalIgnoreCase);
                    if (newSound != cfg.EnableSoundFeedback)
                    {
                        cfg.EnableSoundFeedback = newSound;
                        changed = true;
                    }
                }

                if (map.TryGetValue("biometrico_enable_popup", out var sPopup))
                {
                    bool newPopup = sPopup == "1" || sPopup.Equals("true", StringComparison.OrdinalIgnoreCase);
                    if (newPopup != cfg.EnablePopupNotifications)
                    {
                        cfg.EnablePopupNotifications = newPopup;
                        changed = true;
                    }
                }

                if (changed)
                {
                    cfg.Save();
                }
            }
            catch
            {
                // Si no hay conexión temporal a MySQL, conservar config.json local
            }

            return (changed, bridgeRestart);
        }

        public bool TestConnection(out string error)
        {
            try
            {
                using var conn = new MySqlConnection(_config.GetConnectionString());
                conn.Open();
                error = "";
                return true;
            }
            catch (Exception ex)
            {
                error = ex.Message;
                return false;
            }
        }
    }
}
