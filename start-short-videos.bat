@echo off
setlocal enabledelayedexpansion

rem ============================================================
rem  short-videos one-click launcher (ASCII only, safe for any codepage)
rem  Public port 8090 (browser) / Internal port 8091 (self-call)
rem  Windows PHP built-in server is single threaded, while parse.php
rem  calls local parsers over HTTP, so two instances are required.
rem ============================================================

set "ROOT=%~dp0"
if "%ROOT:~-1%"=="\" set "ROOT=%ROOT:~0,-1%"

set "PUBLIC_PORT=8090"
set "INNER_PORT=8091"

rem ---------- 1. locate php.exe ----------
set "PHP_EXE="
for /f "delims=" %%I in ('where php 2^>nul') do (
    if not defined PHP_EXE set "PHP_EXE=%%I"
)
if not defined PHP_EXE (
    if exist "%LOCALAPPDATA%\Microsoft\WinGet\Links\php.exe" set "PHP_EXE=%LOCALAPPDATA%\Microsoft\WinGet\Links\php.exe"
)
if not defined PHP_EXE (
    if exist "%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.NTS.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe" set "PHP_EXE=%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.NTS.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe"
)
if not defined PHP_EXE (
    echo [ERROR] php.exe not found.
    echo         Install PHP 8.0+ first:  winget install PHP.PHP.NTS.8.3
    echo.
    pause
    exit /b 1
)

rem ---------- 2. already running? just open browser ----------
netstat -ano | findstr /c:":%PUBLIC_PORT% " | findstr /c:"LISTENING" >nul 2>&1
if not errorlevel 1 (
    echo Service already running, opening browser...
    start "" "http://127.0.0.1:%PUBLIC_PORT%/"
    ping -n 2 127.0.0.1 >nul
    exit /b 0
)

rem ---------- 3. first run: init sqlite database ----------
if not exist "%ROOT%\data\keys.db" (
    echo Initializing database ...
    "%PHP_EXE%" "%ROOT%\init_db.php"
    echo.
)

rem ---------- 4. start internal instance (used by parse.php) ----------
if not exist "%ROOT%\logs" mkdir "%ROOT%\logs"
set "SV_BASE_URL=http://127.0.0.1:%INNER_PORT%"
set "SV_PUBLIC_PORT=%PUBLIC_PORT%"

start "" /b "%PHP_EXE%" -S 127.0.0.1:%INNER_PORT% -t "%ROOT%" > "%ROOT%\logs\internal.log" 2>&1

rem ---------- 5. start public instance ----------
start "" /b "%PHP_EXE%" -S 127.0.0.1:%PUBLIC_PORT% -t "%ROOT%" > "%ROOT%\logs\server.log" 2>&1

rem ---------- 6. wait until public port is listening ----------
set /a TRY=0
:WAIT_PORT
set /a TRY+=1
netstat -ano | findstr /c:":%PUBLIC_PORT% " | findstr /c:"LISTENING" >nul 2>&1
if not errorlevel 1 goto READY
if %TRY% GEQ 20 goto FAILED
ping -n 2 127.0.0.1 >nul
goto WAIT_PORT

:READY
start "" "http://127.0.0.1:%PUBLIC_PORT%/"
echo ============================================================
echo   short-videos is running
echo   Open:      http://127.0.0.1:%PUBLIC_PORT%/
echo   Internal:  http://127.0.0.1:%INNER_PORT%/  (self-call only)
echo   Logs:      %ROOT%\logs
echo.
echo   Browser should open automatically.
echo   Close this window to stop the service.
echo ============================================================
echo.
pause
exit /b 0

:FAILED
echo [ERROR] Startup timeout, port %PUBLIC_PORT% is not listening.
echo         Check log: %ROOT%\logs\server.log
echo.
pause
exit /b 1
