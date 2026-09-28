@echo off
REM ---------------------------------------------------------------------------
REM  Volta os dados de demonstracao ao estado original.
REM
REM  Use depois de um ensaio, para a apresentacao comecar limpa:
REM  2 espacos, 2 eventos e 4 sessoes. Tudo o que foi cadastrado a mais
REM  durante os testes e descartado.
REM ---------------------------------------------------------------------------
setlocal
set "ARQUIVO=%~dp0src\backend\dados.json"

if not exist "%ARQUIVO%" (
  echo.
  echo   Os dados ja estao no estado original.
  echo.
  pause
  exit /b 0
)

echo.
echo   Isto apaga tudo o que foi cadastrado e volta aos dados
echo   de demonstracao originais.
echo.
choice /c SN /m "   Confirma"
if errorlevel 2 (
  echo.
  echo   Nada foi alterado.
  echo.
  pause
  exit /b 0
)

del /q "%ARQUIVO%"
echo.
echo   Pronto. Os dados originais voltam no proximo acesso ao sistema.
echo.
pause
