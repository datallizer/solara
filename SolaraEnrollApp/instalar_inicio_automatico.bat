@echo off
echo ======================================================
echo   Solara Biometrico - Configurar inicio automatico
echo ======================================================

set "EXE_PATH=%~dp0bin\Release\net6.0-windows\SolaraEnrollApp.exe"
if not exist "%EXE_PATH%" (
    set "EXE_PATH=%~dp0bin\Debug\net6.0-windows\SolaraEnrollApp.exe"
)

if not exist "%EXE_PATH%" (
    echo [ERROR] No se encontro SolaraEnrollApp.exe. Compila primero el proyecto.
    pause
    exit /b 1
)

reg add "HKCU\Software\Microsoft\Windows\CurrentVersion\Run" /v "SolaraBiometrico" /t REG_SZ /d "\"%EXE_PATH%\" --background" /f
if %errorlevel% equ 0 (
    echo [OK] Solara Biometrico se iniciara automaticamente al iniciar sesion en Windows.
    echo Ejecutable registrado: %EXE_PATH%
) else (
    echo [ERROR] No se pudo registrar en el inicio automatico de Windows.
)
pause
