using System;
using Microsoft.Win32;

namespace SolaraEnrollApp.Services
{
    public static class StartupManager
    {
        private const string RunKeyPath = @"Software\Microsoft\Windows\CurrentVersion\Run";
        private const string AppValueName = "SolaraBiometrico";

        public static string GetExecutablePath()
        {
            return Environment.ProcessPath ?? System.Diagnostics.Process.GetCurrentProcess().MainModule?.FileName ?? "";
        }

        public static bool IsAutoStartEnabled()
        {
            try
            {
                using var key = Registry.CurrentUser.OpenSubKey(RunKeyPath, false);
                var value = key?.GetValue(AppValueName) as string;
                return !string.IsNullOrWhiteSpace(value);
            }
            catch
            {
                return false;
            }
        }

        public static bool SetAutoStart(bool enable, out string error)
        {
            error = "";
            try
            {
                using var key = Registry.CurrentUser.OpenSubKey(RunKeyPath, true)
                    ?? Registry.CurrentUser.CreateSubKey(RunKeyPath, true);

                if (enable)
                {
                    string exePath = GetExecutablePath();
                    if (string.IsNullOrWhiteSpace(exePath))
                    {
                        error = "No se pudo determinar la ruta del ejecutable.";
                        return false;
                    }
                    key.SetValue(AppValueName, $"\"{exePath}\" --background");
                }
                else
                {
                    if (key.GetValue(AppValueName) != null)
                        key.DeleteValue(AppValueName, false);
                }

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
