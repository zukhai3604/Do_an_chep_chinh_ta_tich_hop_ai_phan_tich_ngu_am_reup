# VuiLe System

## Yêu cầu
- Docker Desktop (WSL2)
- Git
- Ollama
- Flutter `3.41.6`
- JDK 17
- Android Studio

## Truy cập
- CMS: `http://localhost:8080/cms`
- Admin: `admin@vuile.com` / `password`
- Học viên: `student@vuile.com` / `password`
- API: `http://localhost:8080/api/`
- MySQL: `127.0.0.1:3307` | DB: `vuile_db` | `root` / `root`
- Ollama: `http://localhost:11434/`

## Cài đặt

### 1. Laradock & Docker
```bash
cd laradock
cp .env.example .env
```

Cập nhật `laradock/.env`:
```env
PHP_VERSION=8.4
NGINX_HOST_HTTP_PORT=8080
WORKSPACE_INSTALL_FFMPEG=true
PHP_FPM_FFMPEG=true
PHP_WORKER_INSTALL_REDIS=true

MYSQL_VERSION=8.4
MYSQL_DATABASE=vuile_db
MYSQL_USER=vuile
MYSQL_PASSWORD=123456
MYSQL_ROOT_PASSWORD=root
MYSQL_PORT=3307

REDIS_PASSWORD=secret_redis
```

```bash
docker compose up -d nginx mysql php-fpm workspace redis php-worker
```

### 2. Backend Laravel
```bash
docker compose exec --user=laradock workspace bash
cd /var/www/vui_le_cms
composer install
cp .env.example .env
php artisan key:generate
```

Cập nhật `vui_le_cms/.env`:
```env
APP_URL=http://localhost:8080

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=vuile_db
DB_USERNAME=root
DB_PASSWORD=root

CACHE_STORE=redis
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PASSWORD=secret_redis
REDIS_PORT=6379

WHISPER_PATH=/var/www/whisper.cpp/build/bin/whisper-cli
WHISPER_MODEL_PATH=/var/www/whisper.cpp/models/ggml-base.en.bin
FFMPEG_PATH=ffmpeg
WHISPER_THREADS=4
WHISPER_MAX_EXECUTION_SECONDS=1200

AI_COACH_ENABLED=true
AI_COACH_SYNC=true
OLLAMA_URL=http://host.docker.internal:11434
OLLAMA_MODEL=qwen2.5:7b
```

### 3. Database & Laravel
Chọn 1 trong 2:

```bash
# Migration + Seed
php artisan migrate:fresh --seed
```

```cmd
:: Import backup (CMD / Git Bash tại laradock/)
docker compose exec -T mysql mysql --default-character-set=utf8mb4 -u root -proot vuile_db < ../vui_le_cms/database/vuile_db_backup.sql
```

Chạy tiếp trong `workspace` (`/var/www/vui_le_cms`):
```bash
php artisan cms:sync-permissions
php artisan storage:link --relative --force
php artisan optimize:clear
exit
```

Tại `laradock/`:
```bash
docker compose restart php-worker
```

Queue Whisper (tùy chọn):
```bash
docker compose exec --user=laradock workspace php /var/www/vui_le_cms/artisan queue:work database --queue=whisper-low --sleep=3 --tries=3 --timeout=1200
```

### 4. Whisper.cpp (nếu chưa có binary / model)
```bash
docker compose exec --user=laradock workspace bash -lc "cd /var/www/whisper.cpp/models && bash download-ggml-model.sh base.en && cd /var/www/whisper.cpp && cmake -B build && cmake --build build -j --config Release"
```

### 5. Ollama
```bash
ollama pull qwen2.5:7b
docker compose exec -T php-fpm curl -sS http://host.docker.internal:11434/api/tags
```

### 6. Flutter
```powershell
flutter config --jdk-dir="C:\duong-dan-toi-jdk-17"
flutter doctor --android-licenses
cd ../vuile
flutter clean
flutter pub get

# Google Sign-In (lấy SHA-1/SHA-256 thêm lên Firebase -> tải lại google-services.json vào vuile/android/app/)
keytool -list -v -keystore "$env:USERPROFILE\.android\debug.keystore" -alias androiddebugkey -storepass android -keypass android

# Android Emulator
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8080/api

# Chrome
flutter run -d chrome --dart-define=API_BASE_URL=http://localhost:8080/api

# Thiết bị thật
flutter run --dart-define=API_BASE_URL=http://<IP_MAY_TINH>:8080/api
```
