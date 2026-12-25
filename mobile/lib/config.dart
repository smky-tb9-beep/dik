/// Runtime configuration for the DIS mobile app.
///
/// Override on physical devices (same Wi-Fi as XAMPP) with:
/// `flutter run --dart-define=API_BASE_URL=http://<YOUR_PC_LAN_IP>/DIS/public/api/v1`
class AppConfig {
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2/DIS/public/api/v1',
  );

  static const int primaryGreenHex = 0xFF06392A;
  static const int backgroundHex = 0xFFFAFAF8;
}
