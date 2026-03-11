@echo off
title NanoContent Pro - PHP API
color 0B
cls
echo =============================================
echo   NanoContent Pro  ^|  Plain PHP + XAMPP
echo =============================================
echo.

:: Kill any previous PHP server on port 8001
for /f "tokens=5" %%a in ('netstat -aon 2^>nul ^| findstr ":8001 "') do (
    taskkill /F /PID %%a >nul 2>&1
)

:: Check MySQL
echo [1/2] Checking MySQL (XAMPP)...
netstat -ano | find ":3306" >nul 2>&1
if errorlevel 1 (
    color 0C
    echo.
    echo  ERROR: MySQL tidak berjalan!
    echo  Buka XAMPP Control Panel, klik START di MySQL.
    echo.
    pause
    exit /b 1
)
echo         MySQL OK on port 3306

echo.
echo [2/2] Starting PHP server on port 8001...
echo.
echo =============================================
echo  Dashboard : http://localhost:8001/dashboard
echo  API       : http://localhost:8001/api/
echo.
echo  PERTAMA KALI? Buka:
echo  http://localhost:8001/setup/migrate.php?token=setup123
echo =============================================
echo.

cd /d %~dp0

:: Try XAMPP PHP (most common)
if exist "C:\xampp\php\php.exe" (
    start "" "http://localhost:8001/dashboard"
    C:\xampp\php\php.exe -S localhost:8001 router.php
    goto :eof
)

:: Try XAMPP 8.x alternate path
if exist "C:\xampp8\php\php.exe" (
    start "" "http://localhost:8001/dashboard"
    C:\xampp8\php\php.exe -S localhost:8001 router.php
    goto :eof
)

:: Try WAMP
if exist "C:\wamp64\bin\php\php8.2.0\php.exe" (
    start "" "http://localhost:8001/dashboard"
    C:\wamp64\bin\php\php8.2.0\php.exe -S localhost:8001 router.php
    goto :eof
)

:: Try system PHP (if added to PATH)
where php >nul 2>&1
if %ERRORLEVEL% == 0 (
    start "" "http://localhost:8001/dashboard"
    php -S localhost:8001 router.php
    goto :eof
)

color 0C
echo.
echo  ERROR: PHP tidak ditemukan!
echo  Pastikan XAMPP sudah install di C:\xampp\
echo  atau tambahkan PHP ke PATH.
echo.
pause
