using System;
using System.Collections.Generic;
using System.Runtime.InteropServices;
using System.Text;

namespace SolaraEnrollApp.Services
{
    /// <summary>
    /// Utilidades Win32 livianas para detectar desconexión/conexión física de dispositivos USB:
    /// 1) Registro de WM_DEVICECHANGE (GUID_DEVINTERFACE_USB_DEVICE) en la ventana oculta de bandeja.
    /// 2) Enumeración instantánea (<1ms) de dispositivos USB presentes vía SetupAPI.
    /// </summary>
    public static class UsbDeviceWatcher
    {
        public const int WM_DEVICECHANGE = 0x0219;
        public const int DBT_DEVNODES_CHANGED = 0x0007;
        public const int DBT_DEVICEARRIVAL = 0x8000;
        public const int DBT_DEVICEREMOVECOMPLETE = 0x8004;

        private const int DBT_DEVTYP_DEVICEINTERFACE = 5;
        private const int DIGCF_PRESENT = 0x00000002;
        private const int DIGCF_ALLCLASSES = 0x00000004;

        // GUID_DEVINTERFACE_USB_DEVICE
        private static readonly Guid GuidDevInterfaceUsbDevice = new Guid("A5DCBF10-6530-11D2-901F-00C04FB951ED");

        [StructLayout(LayoutKind.Sequential)]
        private struct DEV_BROADCAST_DEVICEINTERFACE
        {
            public int dbcc_size;
            public int dbcc_devicetype;
            public int dbcc_reserved;
            public Guid dbcc_classguid;
            public short dbcc_name;
        }

        [StructLayout(LayoutKind.Sequential)]
        private struct SP_DEVINFO_DATA
        {
            public uint cbSize;
            public Guid ClassGuid;
            public uint DevInst;
            public IntPtr Reserved;
        }

        [DllImport("user32.dll", CharSet = CharSet.Auto, SetLastError = true)]
        private static extern IntPtr RegisterDeviceNotification(IntPtr hRecipient, IntPtr NotificationFilter, int Flags);

        [DllImport("user32.dll", SetLastError = true)]
        private static extern bool UnregisterDeviceNotification(IntPtr Handle);

        [DllImport("setupapi.dll", CharSet = CharSet.Auto, SetLastError = true)]
        private static extern IntPtr SetupDiGetClassDevs(
            IntPtr ClassGuid,
            string? Enumerator,
            IntPtr hwndParent,
            int Flags);

        [DllImport("setupapi.dll", SetLastError = true)]
        private static extern bool SetupDiEnumDeviceInfo(
            IntPtr DeviceInfoSet,
            uint MemberIndex,
            ref SP_DEVINFO_DATA DeviceInfoData);

        [DllImport("setupapi.dll", CharSet = CharSet.Auto, SetLastError = true)]
        private static extern bool SetupDiGetDeviceInstanceId(
            IntPtr DeviceInfoSet,
            ref SP_DEVINFO_DATA DeviceInfoData,
            StringBuilder DeviceInstanceId,
            int DeviceInstanceIdSize,
            out int RequiredSize);

        [DllImport("setupapi.dll", SetLastError = true)]
        private static extern bool SetupDiDestroyDeviceInfoList(IntPtr DeviceInfoSet);

        public static IntPtr RegisterUsbNotification(IntPtr windowHandle)
        {
            if (windowHandle == IntPtr.Zero) return IntPtr.Zero;
            IntPtr buffer = IntPtr.Zero;
            try
            {
                var dbi = new DEV_BROADCAST_DEVICEINTERFACE
                {
                    dbcc_devicetype = DBT_DEVTYP_DEVICEINTERFACE,
                    dbcc_reserved = 0,
                    dbcc_classguid = GuidDevInterfaceUsbDevice,
                    dbcc_name = 0
                };
                dbi.dbcc_size = Marshal.SizeOf(dbi);
                buffer = Marshal.AllocHGlobal(dbi.dbcc_size);
                Marshal.StructureToPtr(dbi, buffer, true);
                return RegisterDeviceNotification(windowHandle, buffer, 0);
            }
            catch
            {
                return IntPtr.Zero;
            }
            finally
            {
                if (buffer != IntPtr.Zero)
                    Marshal.FreeHGlobal(buffer);
            }
        }

        public static void UnregisterUsbNotification(IntPtr handle)
        {
            if (handle == IntPtr.Zero) return;
            try { UnregisterDeviceNotification(handle); } catch { }
        }

        /// <summary>
        /// Devuelve los Instance IDs de todos los dispositivos USB conectados físicamente en Windows.
        /// </summary>
        public static HashSet<string> GetPresentUsbDevices()
        {
            var result = new HashSet<string>(StringComparer.OrdinalIgnoreCase);
            IntPtr hDevInfo = IntPtr.Zero;
            try
            {
                hDevInfo = SetupDiGetClassDevs(IntPtr.Zero, "USB", IntPtr.Zero, DIGCF_PRESENT | DIGCF_ALLCLASSES);
                if (hDevInfo == IntPtr.Zero || hDevInfo == new IntPtr(-1))
                    return result;

                var devInfoData = new SP_DEVINFO_DATA
                {
                    cbSize = (uint)Marshal.SizeOf<SP_DEVINFO_DATA>()
                };

                var sb = new StringBuilder(512);
                uint index = 0;
                while (SetupDiEnumDeviceInfo(hDevInfo, index, ref devInfoData))
                {
                    index++;
                    sb.Clear();
                    if (SetupDiGetDeviceInstanceId(hDevInfo, ref devInfoData, sb, sb.Capacity, out _))
                    {
                        string id = sb.ToString();
                        if (!string.IsNullOrEmpty(id))
                            result.Add(id);
                    }
                }
            }
            catch
            {
                // Devolver conjunto vacío para no disparar falsos positivos
            }
            finally
            {
                if (hDevInfo != IntPtr.Zero && hDevInfo != new IntPtr(-1))
                    SetupDiDestroyDeviceInfoList(hDevInfo);
            }

            return result;
        }
    }
}
