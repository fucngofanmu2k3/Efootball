@echo off
chcp 65001 > nul
title EFootball Store Launcher
echo ======================================================================
echo              FUCSPORTS EFOOTBALL STORE - WEB LAUNCHER
echo ======================================================================
echo.
echo [1] Kiem tra ket noi den XAMPP Apache (cong 80)...
netstat -ano | findstr :80 | findstr LISTENING > nul
if %errorlevel% == 0 (
    echo [✓] Phat hien XAMPP Apache dang hoat dong!
    echo Dang mo website tren trinh duyet: http://localhost/Efootball/
    start http://localhost/Efootball/
) else (
    echo [!] XAMPP Apache chua duoc bat.
    echo Tu dong chay PHP Development Server tai http://localhost:8000 ...
    start http://localhost:8000
    php -S localhost:8000
)
echo ======================================================================
pause
