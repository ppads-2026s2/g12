@echo off
REM ---------------------------------------------------------------------------
REM  Sistema de Gestao de Eventos e Auditorios - Grupo G12 (PPADS-2026s2)
REM
REM  Sobe a aplicacao no proprio computador e abre o navegador.
REM  Os dados ficam no MySQL configurado em src/backend/config.local.php.
REM ---------------------------------------------------------------------------
setlocal
cd /d "%~dp0src"

REM Procura o PHP: primeiro no PATH, depois na instalacao em C:\php
set "PHP="
where php >nul 2>&1 && set "PHP=php"
if not defined PHP if exist "C:\php\php.exe" set "PHP=C:\php\php.exe"

if not defined PHP (
  echo.
  echo   Nao encontrei o PHP nesta maquina.
  echo   Instale o PHP 7.4 ou superior, ou edite este arquivo
  echo   apontando a variavel PHP para o php.exe.
  echo.
  pause
  exit /b 1
)

echo.
echo   ============================================================
echo    Sistema de Gestao de Eventos e Auditorios - Grupo G12
echo   ============================================================
echo.
echo    Endereco: http://localhost:8000/frontend/index.html
echo.
echo    Deixe ESTA JANELA ABERTA durante a apresentacao.
echo    Para encerrar: feche a janela ou pressione Ctrl+C.
echo.
echo   ------------------------------------------------------------
echo.

REM Abre o navegador 2 segundos depois, quando o servidor ja subiu.
start "" /min cmd /c "timeout /t 2 /nobreak >nul & start "" http://localhost:8000/frontend/index.html"

"%PHP%" -S localhost:8000 -t .
