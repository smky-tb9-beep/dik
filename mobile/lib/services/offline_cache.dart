import 'dart:convert';
import 'package:shared_preferences/shared_preferences.dart';

class CachedEntry {
  final Map<String, dynamic> data;
  final DateTime savedAt;
  CachedEntry(this.data, this.savedAt);
}

/// Lightweight local JSON cache so DIS stays usable on weak or offline mobile data.
class OfflineCache {
  static const _prefix = 'dis_cache_v1_';

  static Future<void> save(String key, Map<String, dynamic> data) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final payload = jsonEncode({
        'ts': DateTime.now().millisecondsSinceEpoch,
        'data': data,
      });
      await prefs.setString('$_prefix$key', payload);
    } catch (_) {}
  }

  static Future<CachedEntry?> load(String key) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final raw = prefs.getString('$_prefix$key');
      if (raw == null || raw.isEmpty) return null;
      final decoded = jsonDecode(raw);
      if (decoded is! Map<String, dynamic>) return null;
      final ts = decoded['ts'];
      final data = decoded['data'];
      if (ts is! int || data is! Map) return null;
      return CachedEntry(
        Map<String, dynamic>.from(data),
        DateTime.fromMillisecondsSinceEpoch(ts),
      );
    } catch (_) {
      return null;
    }
  }
}
