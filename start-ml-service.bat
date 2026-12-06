@echo off
title El-3awatleya ML Service (FastAPI - Port 5000)
chcp 65001 >nul
color 0B
echo =======================================================
echo    تشغيل خادم الذكاء الاصطناعي (El-3awatleya ML API)
echo    1. Fake Job & Scam Detection (LinearSVC)
echo    2. Candidate Market Segmentation (TF-IDF + SVD + KMeans)
echo =======================================================
echo.
cd /d "%~dp0ml"
set "ML_PY=python"
if exist "%LOCALAPPDATA%\Programs\Python\Python313\python.exe" set "ML_PY=%LOCALAPPDATA%\Programs\Python\Python313\python.exe"
"%ML_PY%" -m uvicorn api:app --host 127.0.0.1 --port 5000
pause
