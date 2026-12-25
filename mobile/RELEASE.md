# DIS Mobile — Production & Google Play Release Checklist

## 1. Deploy the PHP Backend to HTTPS
1. Upload the DIS PHP project to your production host with **HTTPS** enabled.
2. Import/run `schema.sql` (includes `api_tokens` and `device_push_tokens`).
3. Verify `https://<your-domain>/api/v1/bootstrap.php` returns `{"ok":true,...}`.
   *(Release Android builds block plain HTTP by design.)*

## 2. Create Your Android Release Signing Key (One-Time)
```powershell
keytool -genkey -v -keystore d:\xampp\htdocs\DIS\mobile\android\dis-upload-key.jks -storetype JKS -keyalg RSA -keysize 2048 -validity 10000 -alias dis
```
Then create `mobile/android/key.properties` (**never commit this file or the `.jks` to Git**):
```properties
storePassword=YOUR_STORE_PASSWORD
keyPassword=YOUR_KEY_PASSWORD
keyAlias=dis
storeFile=../dis-upload-key.jks
```

## 3. Build Play Store Bundle (`.aab`) or Direct `.apk`
- **Google Play Store (`.aab`):**
  ```powershell
  cd d:\xampp\htdocs\DIS\mobile
  flutter build appbundle --release --dart-define=API_BASE_URL=https://YOUR_DOMAIN/api/v1
  ```
  Output: `mobile/build/app/outputs/bundle/release/app-release.aab`

- **Direct Android APK (split per ABI for smallest ~15 MB download):**
  ```powershell
  cd d:\xampp\htdocs\DIS\mobile
  flutter build apk --release --split-per-abi --dart-define=API_BASE_URL=https://YOUR_DOMAIN/api/v1
  ```
  Output: `mobile/build/app/outputs/flutter-apk/app-arm64-v8a-release.apk`

## 4. Enable Live Push Notifications (FCM) When Ready
1. Create a free Firebase project → add Android app with package `pk.dikhan.dis_mobile`.
2. Download `google-services.json` into `mobile/android/app/`.
3. Download a Firebase Service Account JSON to `storage/fcm-service-account.json` on your PHP server and define `FCM_SERVICE_ACCOUNT` in `storage/secrets.php`.
4. `src/push.php` (`push_broadcast_topic('mandi', ...)`) will automatically start delivering live FCM notifications.

## 5. Google Play Data Forms
- Set `CONTACT_EMAIL` on the server: it is shown on the privacy page.
- Privacy policy URL: `https://<your-domain>/privacy.php`
- Account deletion URL: `https://<your-domain>/account_delete.php`
- Update `public/privacy.php` before turning on push notifications.
