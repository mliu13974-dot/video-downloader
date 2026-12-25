@echo off
setlocal enabledelayedexpansion

echo Stopping short-videos service (ports 8090 / 8091) ...

for %%P in (8090 8091) do (
    for /f "tokens=5" %%I in ('netstat -ano ^| findstr /c:":%%P " ^| findstr /c:"LISTENING"') do (
        taskkill /F /PID %%I >nul 2>&1
        echo   stopped PID %%I on port %%P
    )
)

echo Done.
ping -n 3 127.0.0.1 >nul
