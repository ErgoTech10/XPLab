@echo off
setlocal
set "XPLAB_OUTILS=%~dp0outils"
if not exist "%XPLAB_OUTILS%\python\python.exe" (
    echo Extrayez le ZIP complet de demonstration avant de lancer XPLab.
    pause
    exit /b 1
)
set "PATH=%XPLAB_OUTILS%\python;%PATH%"
"%XPLAB_OUTILS%\python\python.exe" "%~dp0scripts\lancer_demo.py" --mariadb "%XPLAB_OUTILS%\mariadb-10.4.32-winx64\bin" %*
if errorlevel 1 (
    echo.
    echo Le lancement a echoue. Consultez le message ci-dessus.
    pause
    exit /b 1
)
