using System;
using System.Linq;
using System.Threading;
using System.Windows.Forms;

namespace SolaraEnrollApp
{
    internal static class Program
    {
        private const string MutexName = @"Global\SolaraBiometricoAgentMutex";

        [STAThread]
        static void Main(string[] args)
        {
            using var mutex = new Mutex(true, MutexName, out bool createdNew);
            if (!createdNew)
            {
                // Ya existe una instancia en ejecución (en bandeja del sistema)
                return;
            }

            bool startInBackground = args.Any(a =>
                a.Equals("--background", StringComparison.OrdinalIgnoreCase) ||
                a.Equals("-b", StringComparison.OrdinalIgnoreCase) ||
                a.Equals("--minimized", StringComparison.OrdinalIgnoreCase));

            Application.EnableVisualStyles();
            Application.SetCompatibleTextRenderingDefault(false);
            Application.Run(new Form1(startInBackground));
        }
    }
}
