# TGParty - Assembled Source & Deployment Guide

تم تجميع وربط السورس كود بالكامل بنجاح من الأجزاء الخمسة إلى حزمتين متكاملتين وجاهزتين للتشغيل:

1. **`TGParty-server.zip`** (حزمة الخادم - Backend):
   - إطار العمل: Laravel 13 على Octane (Swoole).
   - يشمل كافة الموديلات والميزات (23 موديل مدمج داخل `Modules/`):
     - VoiceRooms (الغرف الصوتية)
     - Live (البث المباشر)
     - Wallet (المحفظة)
     - Gifts (الهدايا)
     - Mall (المتجر)
     - Chat (المحادثات الفورية)
     - Moment (المنشورات واللحظات)
     - Ranking (لوحة الشرف والتصنيفات)
     - Levels (المستويات)
     - DailyPrize (الجائزة اليومية)
     - PaymentGateways (بوابات الدفع)
     - Profile (الملفات الشخصية)
     - Themes (المظاهر والثيمات)
     - AnimatedMedia (تأثيرات SVGA و VAP و PAG)
     - Banners (الإعلانات والشاشات الافتتاحية)
     - Events (الفعاليات)
     - SwitchAccount (تبديل الحسابات)
     - AdvancedLogin (تسجيل الدخول المتقدم)
     - Emoji & Music (السمايلات والموسيقى)
     - WordFilter & Rewards
   - جاهز تماماً للنشر بواسطة Docker Compose مع Caddy (HTTPS تلقائي) و MySQL 8 و Redis و Supervisor.

2. **`TGParty-flutter-app.zip`** (حزمة تطبيق الموبايل - Flutter):
   - يضم كافة واجهات الميزات الـ 22 والمكونات (Components).
   - تم توليد ملف الربط `lib/src/app_modules.dart` وتحديث `pubspec.yaml` وإعدادات الصلاحيات الأصلية (Android/iOS).

---

## خطوات ربط ونشر الخادم (VPS / Cloud Server):

### 1. المتطلبات:
- سيرفر بنظام Ubuntu 22.04 أو 24.04.
- تثبيت Docker و Docker Compose:
  ```bash
  curl -fsSL https://get.docker.com -o get-docker.sh && sh get-docker.sh
  ```
- فتح المنافذ 80 و 443 في جدار الحماية (Firewall).
- توجيه دومين (DNS A Record) إلى IP السيرفر.

### 2. فك الضغط والتجهيز:
```bash
mkdir -p /var/www/tgparty-server
cd /var/www/tgparty-server
unzip TGParty-server.zip

# نسخ ملفات الإعداد
cp .env.example .env
cp docker-compose.example.yml docker-compose.yml
cp docker/Caddyfile.app.example Caddyfile
```

### 3. ضبط ملف البيئة `.env`:
- توليد مفتاح التطبيق `APP_KEY`:
  ```bash
  php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
  ```
- تعيين `APP_URL=https://your-domain.com`
- تعيين `APP_DOMAIN=your-domain.com`
- تعيين `ACME_EMAIL=your-email@example.com` (لشهادة SSL التلقائية)
- تعيين كلمة مرور قاعدة البيانات `DB_PASSWORD`.
- ضبط إعدادات Pusher Channels للتفاعل اللحظي (Realtime).

### 4. تشغيل السيرفر:
```bash
docker compose up -d --build
```

### 5. تشغيل التهيئة وقاعدة البيانات:
```bash
docker compose exec appgo-app php artisan migrate --seed --force
docker compose exec appgo-app php artisan feature:cache
```

- رابط لوحة التحكم: `https://your-domain.com/admin`
- رابط الـ API للتطبيق: `https://your-domain.com/api`

---

## ربط تطبيق Flutter بالخادم:
في كود Flutter، يتم توجيه التطبيق إلى الخادم عبر:
```bash
flutter run --dart-define=API_BASE_URL=https://your-domain.com
```
