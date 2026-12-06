@echo off
title El-3awatleya Live Link
chcp 65001 >nul
color 0A
echo =======================================================
echo    تشغيل موقع العواطلية وسيرفر النفق المباشر
echo =======================================================
echo.
set "ML_PY=python"
if exist "%LOCALAPPDATA%\Programs\Python\Python313\python.exe" set "ML_PY=%LOCALAPPDATA%\Programs\Python\Python313\python.exe"

echo [1/3] جاري تشغيل سيرفر الذكاء الاصطناعي (FastAPI ML Service)...
start "El-3awatleya ML Service (Port 5000)" /min cmd /c "cd /d ml && "%ML_PY%" -m uvicorn api:app --host 127.0.0.1 --port 5000"

echo [2/3] جاري تشغيل سيرفر PHP المحلي...
start "PHP Server (El-3awatleya)" /min cmd /c "php -S 127.0.0.1:8000 index.php"

timeout /t 3 /nobreak >nul

echo [3/3] جاري إنشاء الرابط المباشر (Public Link)...
echo.
echo عند فتح الرابط لأول مرة، إذا طُلب منك Password أدخل IP جهازك
echo لمعرفة الـ IP اضغط على الرابط اللي هيظهرلك أو افتح https://loca.lt/mytunnelpassword
echo =======================================================
echo.

npx.cmd --yes localtunnel --port 8000
pause

