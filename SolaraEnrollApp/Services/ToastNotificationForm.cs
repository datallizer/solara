using System;
using System.Drawing;
using System.Windows.Forms;

namespace SolaraEnrollApp.Services
{
    /// <summary>
    /// Notificación flotante en la esquina inferior derecha que NO roba el foco
    /// y muestra el resultado del escaneo de asistencia.
    /// </summary>
    public class ToastNotificationForm : Form
    {
        private readonly System.Windows.Forms.Timer _closeTimer;
        private static ToastNotificationForm? _activeToast;

        protected override bool ShowWithoutActivation => true;

        protected override CreateParams CreateParams
        {
            get
            {
                var cp = base.CreateParams;
                cp.ExStyle |= 0x08000000; // WS_EX_NOACTIVATE
                cp.ExStyle |= 0x00000008; // WS_EX_TOPMOST
                cp.ExStyle |= 0x00000080; // WS_EX_TOOLWINDOW
                return cp;
            }
        }

        private ToastNotificationForm(string title, string subtitle, string detail, Color accentColor)
        {
            FormBorderStyle = FormBorderStyle.None;
            StartPosition = FormStartPosition.Manual;
            ShowInTaskbar = false;
            TopMost = true;
            Size = new Size(370, 108);
            BackColor = Color.FromArgb(24, 28, 36);
            Padding = new Padding(0);

            var stripe = new Panel
            {
                Dock = DockStyle.Left,
                Width = 8,
                BackColor = accentColor
            };

            var content = new Panel
            {
                Dock = DockStyle.Fill,
                Padding = new Padding(14, 12, 14, 10),
                BackColor = Color.FromArgb(24, 28, 36)
            };

            var lblTitle = new Label
            {
                Text = title,
                ForeColor = accentColor,
                Font = new Font("Segoe UI", 10.5f, FontStyle.Bold),
                AutoSize = true,
                Location = new Point(14, 10)
            };

            var lblSubtitle = new Label
            {
                Text = subtitle,
                ForeColor = Color.White,
                Font = new Font("Segoe UI", 12f, FontStyle.Bold),
                AutoSize = false,
                Size = new Size(330, 26),
                AutoEllipsis = true,
                Location = new Point(14, 34)
            };

            var lblDetail = new Label
            {
                Text = detail,
                ForeColor = Color.FromArgb(200, 208, 220),
                Font = new Font("Segoe UI", 9.2f, FontStyle.Regular),
                AutoSize = false,
                Size = new Size(330, 36),
                Location = new Point(14, 62)
            };

            content.Controls.Add(lblTitle);
            content.Controls.Add(lblSubtitle);
            content.Controls.Add(lblDetail);

            Controls.Add(content);
            Controls.Add(stripe);

            var workArea = Screen.PrimaryScreen?.WorkingArea ?? new Rectangle(0, 0, 1280, 720);
            Location = new Point(workArea.Right - Width - 18, workArea.Bottom - Height - 18);

            Click += (_, _) => Close();
            content.Click += (_, _) => Close();

            _closeTimer = new System.Windows.Forms.Timer { Interval = 4200 };
            _closeTimer.Tick += (_, _) =>
            {
                _closeTimer.Stop();
                Close();
            };
        }

        public static void ShowToast(string title, string subtitle, string detail, Color accentColor)
        {
            try
            {
                if (_activeToast != null && !_activeToast.IsDisposed)
                {
                    _activeToast.Close();
                    _activeToast.Dispose();
                }

                _activeToast = new ToastNotificationForm(title, subtitle, detail, accentColor);
                _activeToast.Show();
                _activeToast._closeTimer.Start();
            }
            catch { }
        }

        protected override void Dispose(bool disposing)
        {
            if (disposing)
                _closeTimer?.Dispose();
            base.Dispose(disposing);
        }
    }
}
