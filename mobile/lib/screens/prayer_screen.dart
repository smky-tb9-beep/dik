import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/prayer_notifications.dart';
import '../theme/dis_theme.dart';
import 'ramadan_screen.dart';

/// Light & Dark theme-aware celestial glass Prayer & Alerts screen for Dera Ismail Khan.
class PrayerScreen extends StatefulWidget {
  final Map<String, dynamic>? bootstrap;
  final bool isUr;
  final bool isDark;
  final VoidCallback onOpenDrawer;
  final VoidCallback onToggleLang;
  final VoidCallback onToggleDark;
  final VoidCallback onOpenCalendar;
  final VoidCallback? onOpenRamadan;

  const PrayerScreen({
    super.key,
    required this.bootstrap,
    required this.isUr,
    required this.isDark,
    required this.onOpenDrawer,
    required this.onToggleLang,
    required this.onToggleDark,
    required this.onOpenCalendar,
    this.onOpenRamadan,
  });

  @override
  State<PrayerScreen> createState() => _PrayerScreenState();
}

class _PrayerScreenState extends State<PrayerScreen> {
  String _fiqh = 'hanafi';
  final Map<String, bool> _alerts = {
    'Fajr': true,
    'Dhuhr': false,
    'Asr': false,
    'Maghrib': true,
    'Isha': false,
  };
  final Map<String, bool> _topics = {
    'mandi': true,
    'blood': true,
    'jobs': false,
    'notices': true,
  };

  @override
  void initState() {
    super.initState();
    fiqhChosen.addListener(_loadPrefs);
    _loadPrefs();
  }

  @override
  void dispose() {
    fiqhChosen.removeListener(_loadPrefs);
    super.dispose();
  }

  Future<void> _loadPrefs() async {
    final prefs = await SharedPreferences.getInstance();
    if (!mounted) return;
    setState(() {
      _fiqh = prefs.getString('dis_fiqh') ?? 'hanafi';
      for (final p in _alerts.keys.toList()) {
        final v = prefs.getBool('dis_alert_$p');
        if (v != null) _alerts[p] = v;
      }
      for (final k in _topics.keys.toList()) {
        final v = prefs.getBool('dis_topic_$k');
        if (v != null) _topics[k] = v;
      }
    });
  }

  Future<void> _setFiqh(String f) async {
    if (_fiqh == f) return;
    HapticFeedback.selectionClick();
    setState(() => _fiqh = f);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('dis_fiqh', f);
  }

  Future<void> _toggleAlert(String prayer, bool v, String? hhmm) async {
    HapticFeedback.selectionClick();
    setState(() => _alerts[prayer] = v);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('dis_alert_$prayer', v);
    await PrayerNotifications.syncPrayerAlert(
      prayer: prayer,
      enabled: v,
      hhmm: hhmm,
      isUr: widget.isUr,
    );
  }

  Future<void> _toggleTopic(String topic, bool v) async {
    HapticFeedback.selectionClick();
    setState(() => _topics[topic] = v);
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool('dis_topic_$topic', v);
  }

  String _format12h(String? hhmm) {
    if (hhmm == null || !hhmm.contains(':')) return '—';
    final parts = hhmm.split(':');
    final h = int.tryParse(parts[0]) ?? 0;
    final m = int.tryParse(parts[1]) ?? 0;
    final suffix = h >= 12 ? 'PM' : 'AM';
    final h12 = h % 12 == 0 ? 12 : h % 12;
    return '${h12.toString().padLeft(2, '0')}:${m.toString().padLeft(2, '0')} $suffix';
  }

  Map<String, String>? _nextPrayer(Map<String, dynamic>? times) {
    if (times == null) return null;
    final now = DateTime.now();
    final nowMin = now.hour * 60 + now.minute;
    const order = ['Fajr', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'];
    for (final name in order) {
      final raw = times[name]?.toString();
      if (raw == null || !raw.contains(':')) continue;
      final parts = raw.split(':');
      final mins = (int.tryParse(parts[0]) ?? 0) * 60 + (int.tryParse(parts[1]) ?? 0);
      if (mins > nowMin) {
        final diff = mins - nowMin;
        return {
          'name': name,
          'time': _format12h(raw),
          'in': diff >= 60 ? 'In ${diff ~/ 60}h ${diff % 60}m' : 'In ${diff}m',
        };
      }
    }
    final fajr = times['Fajr']?.toString();
    if (fajr == null || !fajr.contains(':')) return null;
    final parts = fajr.split(':');
    final fMins = (int.tryParse(parts[0]) ?? 0) * 60 + (int.tryParse(parts[1]) ?? 0);
    final diff = (1440 - nowMin) + fMins;
    return {
      'name': 'Fajr',
      'time': _format12h(fajr),
      'in': 'In ${diff ~/ 60}h ${diff % 60}m',
    };
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final topPad = MediaQuery.of(context).padding.top;

    final prayer = widget.bootstrap?['prayer'] is Map
        ? Map<String, dynamic>.from(widget.bootstrap!['prayer'] as Map)
        : null;
    final todayAll = prayer?['today'] is Map
        ? Map<String, dynamic>.from(prayer!['today'] as Map)
        : null;
    final times = todayAll?[_fiqh] is Map
        ? Map<String, dynamic>.from(todayAll![_fiqh] as Map)
        : null;
    final hijri = prayer?['hijri_today'] is Map
        ? (prayer!['hijri_today'] as Map)['label']?.toString()
        : null;
    final next = _nextPrayer(times);

    const prayers = ['Fajr', 'Sunrise', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'];
    const urNames = {
      'Fajr': 'فجر',
      'Sunrise': 'طلوعِ آفتاب',
      'Dhuhr': 'ظہر',
      'Asr': 'عصر',
      'Maghrib': 'مغرب',
      'Isha': 'عشاء',
    };
    const fiqhs = [
      ('hanafi', 'Hanafi', 'حنفی'),
      ('jafaria', 'Jafaria', 'جعفریہ'),
      ('ahle_hadith', 'Ahl-e-Hadith', 'اہلِ حدیث'),
    ];

    const midnightBg = Color(0xFF0A111F);
    const champagneGold = Color(0xFFF3C787);
    const emeraldGlow = Color(0xFF34D399);
    final ink = isDark ? Colors.white : DisColors.ink;
    final inkMuted = isDark ? Colors.white.withValues(alpha: 0.62) : DisColors.slate500;
    final divColor = isDark ? Colors.white.withValues(alpha: 0.08) : const Color(0xFFEAECEF);

    return Container(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomRight,
          colors: isDark
              ? const [midnightBg, Color(0xFF0C1726), Color(0xFF0B2226)]
              : const [Color(0xFFF4F7FA), Color(0xFFEEF3F7), Color(0xFFEDF7F5)],
        ),
      ),
      child: ListView(
        padding: const EdgeInsets.only(bottom: 100),
        children: [
          // 1. Photographic Palm Dusk Hero
          SizedBox(
            height: 242 + topPad,
            width: double.infinity,
            child: Stack(
              fit: StackFit.expand,
              children: [
                Image.asset(
                  'assets/images/nollbagh.jpg',
                  fit: BoxFit.cover,
                  errorBuilder: (_, __, ___) => Container(color: const Color(0xFF131D33)),
                ),
                DecoratedBox(
                  decoration: BoxDecoration(
                    gradient: LinearGradient(
                      begin: Alignment.topCenter,
                      end: Alignment.bottomCenter,
                      colors: isDark
                          ? const [
                              Color(0x99162038),
                              Color(0x66121A2E),
                              Color(0xE60A111F),
                              midnightBg,
                            ]
                          : const [
                              Color(0x88162038),
                              Color(0x55121A2E),
                              Color(0xC8101A30),
                              Color(0xF00F172A),
                            ],
                      stops: const [0.0, 0.35, 0.78, 1.0],
                    ),
                  ),
                ),
                Padding(
                  padding: EdgeInsets.fromLTRB(18, topPad + 10, 18, 18),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(
                        children: [
                          Material(
                            color: Colors.white.withValues(alpha: 0.14),
                            shape: const CircleBorder(),
                            child: InkWell(
                              customBorder: const CircleBorder(),
                              onTap: widget.onOpenDrawer,
                              child: Container(
                                padding: const EdgeInsets.all(10),
                                decoration: BoxDecoration(
                                  shape: BoxShape.circle,
                                  border: Border.all(
                                    color: Colors.white.withValues(alpha: 0.2),
                                  ),
                                ),
                                child: const Icon(
                                  Icons.menu_rounded,
                                  color: Colors.white,
                                  size: 20,
                                ),
                              ),
                            ),
                          ),
                          const Spacer(),
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 13,
                              vertical: 7,
                            ),
                            decoration: BoxDecoration(
                              color: Colors.white.withValues(alpha: 0.14),
                              borderRadius: BorderRadius.circular(22),
                              border: Border.all(
                                color: Colors.white.withValues(alpha: 0.22),
                              ),
                            ),
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                const Icon(
                                  Icons.explore_rounded,
                                  color: champagneGold,
                                  size: 16,
                                ),
                                const SizedBox(width: 6),
                                Text(
                                  ur ? 'قبلہ 255° مغرب' : 'Qibla 255° W',
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontWeight: FontWeight.w700,
                                    fontSize: 12.5,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                      const Spacer(),
                      Text(
                        ur ? 'اگلی نماز • ڈیرہ اسماعیل خان' : 'NEXT PRAYER • DERA ISMAIL KHAN',
                        style: TextStyle(
                          color: Colors.white.withValues(alpha: 0.76),
                          fontSize: 11,
                          fontWeight: FontWeight.w700,
                          letterSpacing: 0.9,
                        ),
                      ),
                      const SizedBox(height: 5),
                      Row(
                        crossAxisAlignment: CrossAxisAlignment.baseline,
                        textBaseline: TextBaseline.alphabetic,
                        children: [
                          Text(
                            next != null
                                ? (ur ? (urNames[next['name']] ?? next['name']!) : next['name']!)
                                : (ur ? 'اوقاتِ نماز' : 'Prayer Times'),
                            style: const TextStyle(
                              color: Colors.white,
                              fontSize: 34,
                              fontWeight: FontWeight.w800,
                              letterSpacing: -0.8,
                            ),
                          ),
                          if (next != null) ...[
                            const SizedBox(width: 12),
                            Text(
                              next['time']!,
                              style: const TextStyle(
                                color: champagneGold,
                                fontSize: 21,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ],
                        ],
                      ),
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          if (next != null)
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 12,
                                vertical: 5,
                              ),
                              decoration: BoxDecoration(
                                color: emeraldGlow.withValues(alpha: 0.16),
                                borderRadius: BorderRadius.circular(20),
                                border: Border.all(
                                  color: emeraldGlow.withValues(alpha: 0.45),
                                ),
                              ),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  const Icon(
                                    Icons.timer_outlined,
                                    size: 14,
                                    color: emeraldGlow,
                                  ),
                                  const SizedBox(width: 5),
                                  Text(
                                    next['in']!,
                                    style: const TextStyle(
                                      color: emeraldGlow,
                                      fontWeight: FontWeight.w700,
                                      fontSize: 12.5,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          if (hijri != null && hijri.isNotEmpty) ...[
                            const SizedBox(width: 10),
                            Expanded(
                              child: Text(
                                hijri,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                  color: Colors.white.withValues(alpha: 0.72),
                                  fontSize: 12.5,
                                  fontWeight: FontWeight.w500,
                                ),
                              ),
                            ),
                          ],
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),

          // 2. Fiqh Switcher Pill (Light & Dark Glass)
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 14, 18, 16),
            child: Container(
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(
                color: isDark
                    ? Colors.white.withValues(alpha: 0.05)
                    : const Color(0xFFE6ECF2),
                borderRadius: BorderRadius.circular(26),
                border: Border.all(
                  color: isDark
                      ? Colors.white.withValues(alpha: 0.1)
                      : Colors.white.withValues(alpha: 0.8),
                ),
              ),
              child: Row(
                children: fiqhs.map((f) {
                  final active = _fiqh == f.$1;
                  return Expanded(
                    child: GestureDetector(
                      onTap: () => _setFiqh(f.$1),
                      child: AnimatedContainer(
                        duration: const Duration(milliseconds: 220),
                        curve: Curves.easeOutCubic,
                        padding: const EdgeInsets.symmetric(vertical: 10),
                        decoration: BoxDecoration(
                          color: active && !isDark ? Colors.white : null,
                          gradient: active && isDark
                              ? LinearGradient(
                                  colors: [
                                    const Color(0xFF4F46E5).withValues(alpha: 0.35),
                                    champagneGold.withValues(alpha: 0.28),
                                  ],
                                )
                              : null,
                          borderRadius: BorderRadius.circular(22),
                          border: active && isDark
                              ? Border.all(
                                  color: champagneGold.withValues(alpha: 0.35),
                                )
                              : null,
                          boxShadow: active && !isDark
                              ? [
                                  BoxShadow(
                                    color: DisColors.slate900.withValues(alpha: 0.06),
                                    blurRadius: 6,
                                    offset: const Offset(0, 2),
                                  ),
                                ]
                              : null,
                        ),
                        alignment: Alignment.center,
                        child: Text(
                          ur ? f.$3 : f.$2,
                          style: TextStyle(
                            fontSize: 13.5,
                            fontWeight: active ? FontWeight.w700 : FontWeight.w500,
                            color: active
                                ? (isDark ? Colors.white : DisColors.slate900)
                                : (isDark
                                    ? Colors.white.withValues(alpha: 0.58)
                                    : DisColors.slate500),
                          ),
                        ),
                      ),
                    ),
                  );
                }).toList(),
              ),
            ),
          ),

          Padding(
            padding: const EdgeInsets.fromLTRB(18, 0, 18, 16),
            child: Row(
              spacing: 10,
              children: [
                for (final (icon, label, open) in [
                  (Icons.calendar_month_outlined, ur ? 'کیلنڈر' : 'Calendar', widget.onOpenCalendar),
                  if (widget.onOpenRamadan != null) (Icons.nights_stay_outlined, ur ? 'رمضان کے اوقات' : 'Ramadan times', widget.onOpenRamadan!),
                ])
                  Expanded(
                    child: OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(
                        foregroundColor: ink,
                        backgroundColor: isDark ? Colors.white.withValues(alpha: 0.05) : Colors.white,
                        side: BorderSide(color: divColor),
                        minimumSize: const Size(0, 48),
                        padding: const EdgeInsets.symmetric(horizontal: 10),
                      ),
                      onPressed: open,
                      icon: Icon(icon, size: 19),
                      label: Text(label, textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w700)),
                    ),
                  ),
              ],
            ),
          ),

          // 3. Prayer Timetable Card (Light & Dark Glass)
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 18),
            child: Container(
              decoration: BoxDecoration(
                color: isDark ? null : Colors.white,
                gradient: isDark
                    ? LinearGradient(
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                        colors: [
                          const Color(0xFF312E81).withValues(alpha: 0.28),
                          Colors.white.withValues(alpha: 0.04),
                          const Color(0xFF065F46).withValues(alpha: 0.22),
                        ],
                      )
                    : null,
                borderRadius: BorderRadius.circular(24),
                border: Border.all(
                  color: isDark
                      ? Colors.white.withValues(alpha: 0.13)
                      : const Color(0xFFE2E8F0),
                ),
                boxShadow: isDark
                    ? null
                    : [
                        BoxShadow(
                          color: DisColors.slate900.withValues(alpha: 0.04),
                          blurRadius: 14,
                          offset: const Offset(0, 4),
                        ),
                      ],
              ),
              clipBehavior: Clip.antiAlias,
              child: times == null
                  ? Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text(
                        ur
                            ? 'نماز کے اوقات لوڈ نہیں ہو سکے۔ ریفریش کریں۔'
                            : 'Prayer times will appear after first sync.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: inkMuted),
                      ),
                    )
                  : Column(
                      children: List.generate(prayers.length, (i) {
                        final p = prayers[i];
                        final isSunrise = p == 'Sunrise';
                        final isMaghrib = p == 'Maghrib';
                        final isNext = next != null && next['name'] == p;
                        final label = ur ? (urNames[p] ?? p) : p;
                        final alertOn = _alerts[p] ?? false;

                        return Column(
                          children: [
                            Container(
                              padding: const EdgeInsets.symmetric(
                                horizontal: 16,
                                vertical: 15,
                              ),
                              decoration: BoxDecoration(
                                gradient: isNext
                                    ? LinearGradient(
                                        colors: isDark
                                            ? [
                                                const Color(0xFF6366F1).withValues(alpha: 0.26),
                                                emeraldGlow.withValues(alpha: 0.12),
                                              ]
                                            : const [
                                                Color(0xFFEEF2FF),
                                                Color(0xFFECFDF5),
                                              ],
                                      )
                                    : null,
                              ),
                              child: Row(
                                children: [
                                  Icon(
                                    isSunrise || isMaghrib
                                        ? Icons.wb_twilight_rounded
                                        : isNext
                                            ? Icons.nights_stay_rounded
                                            : Icons.access_time_rounded,
                                    size: 20,
                                    color: isSunrise || isMaghrib
                                        ? const Color(0xFFF59E0B)
                                        : isNext
                                            ? const Color(0xFF6366F1)
                                            : inkMuted,
                                  ),
                                  const SizedBox(width: 14),
                                  Expanded(
                                    child: Row(
                                      children: [
                                        Text(
                                          label,
                                          style: TextStyle(
                                            color: ink,
                                            fontWeight: isNext
                                                ? FontWeight.w800
                                                : FontWeight.w600,
                                            fontSize: 15.5,
                                          ),
                                        ),
                                        if (isNext) ...[
                                          const SizedBox(width: 10),
                                          Container(
                                            padding: const EdgeInsets.symmetric(
                                              horizontal: 9,
                                              vertical: 3,
                                            ),
                                            decoration: BoxDecoration(
                                              gradient: const LinearGradient(
                                                colors: [
                                                  Color(0xFF6366F1),
                                                  Color(0xFFA855F7),
                                                ],
                                              ),
                                              borderRadius: BorderRadius.circular(12),
                                            ),
                                            child: Text(
                                              ur ? 'اگلی' : 'NEXT',
                                              style: const TextStyle(
                                                color: Colors.white,
                                                fontSize: 10,
                                                fontWeight: FontWeight.w800,
                                                letterSpacing: 0.5,
                                              ),
                                            ),
                                          ),
                                        ],
                                      ],
                                    ),
                                  ),
                                  Text(
                                    _format12h(times[p]?.toString()),
                                    style: TextStyle(
                                      color: isNext || alertOn ? ink : inkMuted,
                                      fontWeight: isNext || alertOn
                                          ? FontWeight.w700
                                          : FontWeight.w500,
                                      fontSize: 15,
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  if (!isSunrise)
                                    GestureDetector(
                                      onTap: () => _toggleAlert(
                                        p,
                                        !alertOn,
                                        times[p]?.toString(),
                                      ),
                                      child: Padding(
                                        padding: const EdgeInsets.all(4),
                                        child: Icon(
                                          alertOn
                                              ? Icons.notifications_active_rounded
                                              : Icons.notifications_off_outlined,
                                          size: 20,
                                          color: alertOn
                                              ? (isDark ? emeraldGlow : DisColors.brand)
                                              : inkMuted,
                                        ),
                                      ),
                                    )
                                  else
                                    const SizedBox(width: 28),
                                ],
                              ),
                            ),
                            if (i < prayers.length - 1)
                              Divider(
                                height: 1,
                                indent: 16,
                                endIndent: 16,
                                color: divColor,
                              ),
                          ],
                        );
                      }),
                    ),
            ),
          ),

          // 4. Alerts & Preferences Card (Light & Dark Glass)
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 24, 20, 10),
            child: Text(
              ur ? 'اطلاعات اور ترتیبات' : 'Alerts & Preferences',
              style: TextStyle(
                color: ink,
                fontWeight: FontWeight.w800,
                fontSize: 15.5,
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 18),
            child: Container(
              decoration: BoxDecoration(
                color: isDark ? Colors.white.withValues(alpha: 0.05) : Colors.white,
                borderRadius: BorderRadius.circular(22),
                border: Border.all(
                  color: isDark
                      ? Colors.white.withValues(alpha: 0.1)
                      : const Color(0xFFE2E8F0),
                ),
              ),
              child: Column(
                children: [
                  SwitchListTile(
                    secondary: Icon(
                      Icons.store_mall_directory_outlined,
                      size: 20,
                      color: isDark ? emeraldGlow : DisColors.brand,
                    ),
                    title: Text(
                      ur ? 'روزانہ منڈی ریٹ' : 'Daily Mandi Rates',
                      style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w600, color: ink),
                    ),
                    activeThumbColor: isDark ? emeraldGlow : DisColors.brand,
                    value: _topics['mandi'] ?? true,
                    onChanged: (v) => _toggleTopic('mandi', v),
                  ),
                  Divider(height: 1, indent: 16, endIndent: 16, color: divColor),
                  SwitchListTile(
                    secondary: Icon(
                      Icons.water_drop_outlined,
                      size: 20,
                      color: isDark ? const Color(0xFFF87171) : DisColors.danger,
                    ),
                    title: Text(
                      ur ? 'ہنگامی خون کی ضرورت' : 'Urgent Blood Requests',
                      style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w600, color: ink),
                    ),
                    activeThumbColor: isDark ? emeraldGlow : DisColors.brand,
                    value: _topics['blood'] ?? true,
                    onChanged: (v) => _toggleTopic('blood', v),
                  ),
                  Divider(height: 1, indent: 16, endIndent: 16, color: divColor),
                  SwitchListTile(
                    secondary: Icon(
                      Icons.dark_mode_outlined,
                      size: 20,
                      color: isDark ? champagneGold : DisColors.slate700,
                    ),
                    title: Text(
                      ur ? 'ڈارک موڈ' : 'Dark Mode',
                      style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w600, color: ink),
                    ),
                    activeThumbColor: isDark ? emeraldGlow : DisColors.brand,
                    value: widget.isDark,
                    onChanged: (_) => widget.onToggleDark(),
                  ),
                  Divider(height: 1, indent: 16, endIndent: 16, color: divColor),
                  ListTile(
                    leading: Icon(Icons.translate_rounded, size: 20, color: inkMuted),
                    title: Text(
                      ur ? 'زبان' : 'Language',
                      style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w600, color: ink),
                    ),
                    trailing: OutlinedButton(
                      onPressed: widget.onToggleLang,
                      child: Text(ur ? 'English' : 'اردو'),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
