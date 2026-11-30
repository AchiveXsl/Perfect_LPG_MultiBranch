@echo off
rem Builds a cPanel upload zip into the dist folder: asks Full build or Changes only.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0deploy\cpanel-build.ps1"
if errorlevel 1 (echo. & echo BUILD FAILED) else (explorer "%~dp0dist")
pause
