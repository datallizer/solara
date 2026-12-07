using System;
using System.IO;
using System.Net;
using System.Net.NetworkInformation;
using System.Net.Sockets;
using System.Text.Json;

namespace SolaraEnrollApp.Services
{
    public class AppConfig
    {
        public string DbServer { get; set; } = "localhost";
        public int DbPort { get; set; } = 3306;
        public string DbUser { get; set; } = "root";
        public string DbPassword { get; set; } = "";
        public string DbName { get; set; } = "solara";
        public int BridgePort { get; set; } = 5005;
        public bool ListenOnLan { get; set; } = true;
        public string BridgeApiKey { get; set; } = "SolaraBio-LAN-2026-Key";
        public bool AllowLanOrigins { get; set; } = true;
        public string[] AllowedOrigins { get; set; } = Array.Empty<string>();
        public int CooldownSeconds { get; set; } = 60;
        public int TemplateRefreshSeconds { get; set; } = 60;
        public int MinMatchScore { get; set; } = 50;
        public bool EnableSoundFeedback { get; set; } = true;
        public bool EnablePopupNotifications { get; set; } = true;

        public string GetConnectionString()
        {
            return $"server={DbServer};port={DbPort};user={DbUser};password={DbPassword};database={DbName};SslMode=None;CharSet=utf8mb4;";
        }

        /// <summary>
        /// Detecta la IP IPv4 privada (LAN) activa de esta PC para reportarla al servidor Solara.
        /// </summary>
        public static string GetLocalLanIp()
        {
            string? fallback = null;
            try
            {
                foreach (var ni in NetworkInterface.GetAllNetworkInterfaces())
                {
                    if (ni.OperationalStatus != OperationalStatus.Up) continue;
                    if (ni.NetworkInterfaceType == NetworkInterfaceType.Loopback ||
                        ni.NetworkInterfaceType == NetworkInterfaceType.Tunnel) continue;

                    var props = ni.GetIPProperties();
                    bool hasGateway = props.GatewayAddresses.Count > 0;
                    foreach (var ua in props.UnicastAddresses)
                    {
                        if (ua.Address.AddressFamily != AddressFamily.InterNetwork) continue;
                        if (IPAddress.IsLoopback(ua.Address)) continue;

                        byte[] b = ua.Address.GetAddressBytes();
                        bool isPrivate = (b[0] == 192 && b[1] == 168) ||
                                         (b[0] == 10) ||
                                         (b[0] == 172 && b[1] >= 16 && b[1] <= 31);
                        if (isPrivate && hasGateway)
                            return ua.Address.ToString();
                        if (isPrivate && fallback == null)
                            fallback = ua.Address.ToString();
                    }
                }
            }
            catch { }

            return fallback ?? "127.0.0.1";
        }

        public static string ConfigFilePath =>
            Path.Combine(AppContext.BaseDirectory, "config.json");

        public static AppConfig Load()
        {
            try
            {
                if (File.Exists(ConfigFilePath))
                {
                    string json = File.ReadAllText(ConfigFilePath);
                    var cfg = JsonSerializer.Deserialize<AppConfig>(json, new JsonSerializerOptions
                    {
                        PropertyNameCaseInsensitive = true
                    });
                    if (cfg != null)
                        return cfg;
                }
            }
            catch
            {
                // Fallback to defaults if config.json is invalid
            }

            var defaults = new AppConfig();
            defaults.Save();
            return defaults;
        }

        public void Save()
        {
            try
            {
                var json = JsonSerializer.Serialize(this, new JsonSerializerOptions { WriteIndented = true });
                File.WriteAllText(ConfigFilePath, json);
            }
            catch
            {
                // Ignore if directory is read-only
            }
        }
    }
}
