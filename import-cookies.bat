@echo off
setlocal enabledelayedexpansion
title Import cookies.txt for ShortParse

rem ============================================================
rem  Put the cookies.txt exported by "Get cookies.txt LOCALLY"
rem  into <this folder>\storage\yt\cookies.txt
rem
rem  Usage:
rem    1) double click  -> uses the newest cookies*.txt in Downloads
rem    2) drag & drop a .txt onto this file -> uses that file
rem
rem  It warns you if the file has no YouTube login cookies
rem  (SAPISID / LOGIN_INFO) - in that case YouTube will still
rem  show "Sign in to confirm you're not a bot".
rem ============================================================

set "ROOT=%~dp0"
set "DST=%ROOT%storage\yt\cookies.txt"
set "SRC=%~1"

if not exist "%ROOT%storage\yt" mkdir "%ROOT%storage\yt" >nul 2>&1

if defined SRC goto HAVE_SRC

echo Scanning Downloads for cookies*.txt ...
for /f "delims=" %%F in ('dir /b /a-d /o-d "%USERPROFILE%\Downloads\cookies*.txt" 2^>nul') do (
    if not defined SRC set "SRC=%USERPROFILE%\Downloads\%%F"
)

if not defined SRC (
    echo.
    echo [ERROR] No cookies*.txt found in Downloads.
    echo         Export it with the Chrome extension first:
    echo           1. open youtube.com and make sure you are signed in
    echo           2. click the extension icon - Export As - Netscape format
    echo.
    pause
    exit /b 1
)

:HAVE_SRC
if not exist "%SRC%" (
    echo [ERROR] File not found: %SRC%
    pause
    exit /b 1
)

for %%A in ("%SRC%") do set "SIZE=%%~zA"

echo Source : %SRC%
echo Size   : %SIZE% bytes
echo Target : %DST%
echo.

findstr /b /c:"# Netscape HTTP Cookie File" "%SRC%" >nul 2>&1
if errorlevel 1 (
    findstr /b /c:"# HTTP Cookie File" "%SRC%" >nul 2>&1
    if errorlevel 1 (
        echo [WARN] This does not look like a Netscape-format cookie file.
        echo        In the extension, choose Format: Netscape ^(not JSON^).
        echo.
    )
)

copy /y "%SRC%" "%DST%" >nul
if errorlevel 1 (
    echo [ERROR] Copy failed.
    pause
    exit /b 1
)

echo [OK] cookies.txt is ready:
echo      %DST%

rem 登录态判定：真正登录过的 YouTube 会话一定带 SAPISID / LOGIN_INFO
set "HASLOGIN="
findstr /i /c:"SAPISID" /c:"LOGIN_INFO" "%DST%" >nul 2>&1
if not errorlevel 1 set "HASLOGIN=1"

if defined HASLOGIN (
    echo      [OK] YouTube login cookies found ^(SAPISID / LOGIN_INFO^).
) else (
    echo.
    echo [WARN] This file has NO YouTube login cookies ^(SAPISID / LOGIN_INFO missing^).
    echo        yt-dlp will be treated as logged-out and YouTube may STILL say
    echo        "Sign in to confirm you're not a bot".
    echo        Make sure youtube.com shows your avatar ^(signed in^) in the tab
    echo        you export from, then export again with the extension.
)

echo.
echo Now go back to the web page and parse the YouTube link again.
echo Keep this file private - it is a plain text login credential.
echo.
ping -n 4 127.0.0.1 >nul
exit /b 0
