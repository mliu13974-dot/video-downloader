@echo off
rem ============================================================
rem  Export YouTube cookies into <this folder>\storage\yt\cookies.txt
rem  (used by yt-dlp to pass YouTube's "Sign in to confirm you're not a bot")
rem
rem  Usage:  export-cookies.bat            (default: edge)
rem          export-cookies.bat chrome
rem          export-cookies.bat firefox
rem
rem  Requirements: you must be logged in to YouTube in that browser,
rem  and the browser must be FULLY CLOSED (it locks the cookie DB
rem  while running, which makes the export fail).
rem
rem  IMPORTANT: Chrome / Edge 127+ encrypt cookies with App-Bound
rem  Encryption. yt-dlp cannot decrypt those, so an export can end up
rem  with only anonymous cookies (no SID / SAPISID / LOGIN_INFO) and
rem  YouTube will STILL ask for sign-in. If this script tells you
rem  "NO YouTube login cookies", use the browser extension
rem  "Get cookies.txt LOCALLY" while signed in, then run import-cookies.bat.
rem ============================================================
setlocal
set "ROOT=%~dp0"
set "BROWSER=%~1"
if "%BROWSER%"=="" set "BROWSER=edge"
set "COOK=%ROOT%storage\yt\cookies.txt"

set "YT=%ROOT%runtime\yt-dlp.exe"
if not exist "%YT%" set "YT=%USERPROFILE%\bin\yt-dlp.exe"
if not exist "%YT%" (
    for /f "delims=" %%I in ('where yt-dlp 2^>nul') do if not defined YT set "YT=%%I"
)
if not exist "%YT%" (
    echo [ERROR] yt-dlp not found. Install: winget install yt-dlp.yt-dlp
    pause
    exit /b 1
)

if not exist "%ROOT%storage\yt" mkdir "%ROOT%storage\yt"

echo.
echo Reading cookies from browser: %BROWSER%
echo Target file: %COOK%
echo.
echo NOTE: if it says "Could not copy Chrome cookie database",
echo       the browser is still running - close ALL its windows
echo       (and end msedge.exe / chrome.exe in Task Manager), retry.
echo.
"%YT%" --cookies-from-browser %BROWSER% --cookies "%COOK%" --skip-download --no-warnings --simulate "https://www.youtube.com/watch?v=jNQXAC9IVRw"

if not exist "%COOK%" (
    echo.
    echo [FAILED] No cookies.txt produced.
    echo          Close the browser completely and retry, or export with the extension
    echo          "Get cookies.txt LOCALLY" and run import-cookies.bat instead.
    echo.
    pause
    exit /b 1
)

rem 登录态判定：真正登录过的 YouTube 会话一定带 SAPISID / LOGIN_INFO
set "HASLOGIN="
findstr /i /c:"SAPISID" /c:"LOGIN_INFO" "%COOK%" >nul 2>&1
if not errorlevel 1 set "HASLOGIN=1"

echo.
for %%F in ("%COOK%") do echo cookies.txt created, size = %%~zF bytes

if defined HASLOGIN (
    echo [OK] Contains YouTube login cookies ^(SAPISID / LOGIN_INFO found^).
    echo      Now re-parse the video in the app.
) else (
    echo.
    echo [WARN] NO YouTube login cookies in cookies.txt ^(SAPISID / LOGIN_INFO missing^).
    echo        Either the browser was not signed in to YouTube, or Chrome/Edge 127+
    echo        App-Bound Encryption blocked yt-dlp from reading them.
    echo.
    echo        Fix:
    echo          1. install the browser extension "Get cookies.txt LOCALLY"
    echo          2. open youtube.com and make sure your avatar is shown ^(signed in^)
    echo          3. click the extension - Export As - Netscape format
    echo          4. double-click import-cookies.bat ^(or drag the txt onto it^)
)
echo.
pause
