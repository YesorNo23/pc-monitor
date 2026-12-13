@echo off
net session >nul 2>&1 || (echo Please "Run as administrator" & pause & exit /b 1)
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0trust.ps1"
pause
