using System;
using System.Collections.Generic;
using System.Linq;
using System.Text;
using System.Threading.Tasks;

namespace SolaraEnrollApp
{
    internal class dbconnection
    {
        public string dbconnect()
        {
             string conn = "server=localhost;user=root;password=;database=solara";
                 return conn;
        }
    }
}
