import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:timezone/data/latest_all.dart' as tz;
import 'package:timezone/timezone.dart' as tz;

/// Schedules daily offline local prayer notifications for D.I. Khan (Asia/Karachi).
class PrayerNotifications {
  static final FlutterLocalNotificationsPlugin _plugin =
      FlutterLocalNotificationsPlugin();
  static bool _ready = false;

  static const _ids = {
    'Fajr': 101,
    'Dhuhr': 102,
    'Asr': 103,
    'Maghrib': 104,
    'Isha': 105,
  };

  static Future<void> init() async {
    if (_ready) return;
    try {
      tz.initializeTimeZones();
      tz.setLocalLocation(tz.getLocation('Asia/Karachi'));
      const android = AndroidInitializationSettings('@mipmap/ic_launcher');
      const ios = DarwinInitializationSettings();
      await _plugin.initialize(
        settings: const InitializationSettings(android: android, iOS: ios),
      );
      _ready = true;
    } catch (_) {}
  }

  static Future<void> requestPermission() async {
    try {
      await init();
      await _plugin
          .resolvePlatformSpecificImplementation<
              AndroidFlutterLocalNotificationsPlugin>()
          ?.requestNotificationsPermission();
    } catch (_) {}
  }

  static Future<void> syncPrayerAlert({
    required String prayer,
    required bool enabled,
    required String? hhmm,
    required bool isUr,
  }) async {
    final id = _ids[prayer];
    if (id == null) return;
    try {
      await init();
      if (!enabled || hhmm == null || !hhmm.contains(':')) {
        await _plugin.cancel(id: id);
        return;
      }
      await requestPermission();
      final parts = hhmm.split(':');
      final hour = int.tryParse(parts[0]) ?? 0;
      final minute = int.tryParse(parts[1]) ?? 0;

      final now = tz.TZDateTime.now(tz.local);
      var scheduled = tz.TZDateTime(
        tz.local,
        now.year,
        now.month,
        now.day,
        hour,
        minute,
      );
      if (scheduled.isBefore(now)) {
        scheduled = scheduled.add(const Duration(days: 1));
      }

      const details = NotificationDetails(
        android: AndroidNotificationDetails(
          'dis_prayer_alerts',
          'Prayer Reminders',
          channelDescription: 'Daily D.I. Khan prayer time notifications',
          importance: Importance.high,
          priority: Priority.high,
        ),
        iOS: DarwinNotificationDetails(),
      );

      await _plugin.zonedSchedule(
        id: id,
        title: isUr ? 'نماز کا وقت: $prayer' : 'Prayer Time: $prayer',
        body: isUr
            ? 'ڈی آئی خان میں $prayer کا وقت ($hhmm) ہو گیا ہے۔'
            : 'It is time for $prayer ($hhmm) in D.I. Khan.',
        scheduledDate: scheduled,
        notificationDetails: details,
        androidScheduleMode: AndroidScheduleMode.inexactAllowWhileIdle,
        matchDateTimeComponents: DateTimeComponents.time,
      );
    } catch (_) {}
  }
}
