import 'dart:async';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/api_client.dart';
import '../services/offline_cache.dart';
import '../theme/dis_theme.dart';
import '../theme/module_style.dart';
import '../widgets/entry_form.dart';
import '../widgets/status_dot.dart';

/// Changes when the fiqh is chosen here, so that the Prayer screen follows.
final fiqhChosen = ValueNotifier<String>('');

const _weekdays = [
  ('Monday', 'پیر'), ('Tuesday', 'منگل'), ('Wednesday', 'بدھ'), ('Thursday', 'جمعرات'), ('Friday', 'جمعہ'), ('Saturday', 'ہفتہ'), ('Sunday', 'اتوار'), //
];

/// 1 = Monday.
String weekdayName(int n, bool ur, {bool short = false}) {
  final w = _weekdays[n - 1];
  return ur ? w.$2 : (short ? w.$1.substring(0, 3) : w.$1);
}

String fiqhName(String f, bool ur) => switch (f) {
      'jafaria' => ur ? 'جعفریہ' : 'Jafaria',
      'ahle_hadith' => ur ? 'اہل حدیث' : 'Ahl-e-Hadith',
      _ => ur ? 'حنفی' : 'Hanafi',
    };

DateTime _day(String ymd) => DateTime.parse('${ymd}T00:00:00Z');
String fullDate(String ymd, bool ur) => '${_day(ymd).day} ${monthName(ymd, ur)}';
int daysUntil(String ymd) => _day(ymd).difference(_day(isoDate(pakistanNow()))).inDays;

/// The Ramadan times, or the last saved ones. When the server has no times, saved ones count only for the same start of Ramadan.
Future<({Map<String, dynamic>? data, bool saved})> loadRamadan(DisApiClient api) async {
  try {
    final d = await api.ramadan();
    if (d['open'] == true && (d['tables'] as Map).containsValue(null)) {
      final old = (await OfflineCache.load('ramadan'))?.data;
      return old != null && old['open'] == true && old['starts'] == d['starts'] && old['ends'] == d['ends'] ? (data: old, saved: true) : (data: d, saved: false);
    }
    await OfflineCache.save('ramadan', d);
    return (data: d, saved: false);
  } catch (_) {
    return (data: (await OfflineCache.load('ramadan'))?.data, saved: true);
  }
}

/// The days of one fiqh; empty when its times are missing or this Ramadan is over.
List<Map<String, dynamic>> fastRows(Map<String, dynamic>? data, String fiqh) => data == null || data['open'] != true || daysUntil('${data['ends']}') < 0
    ? const []
    : [for (final r in (data['tables'] as Map)[fiqh] as List? ?? const []) Map<String, dynamic>.from(r as Map)];

/// What comes next and in how many minutes. The same rule as fast_next() in src/ramadan.php.
(String, int)? fastNext(List<Map<String, dynamic>> rows, DateTime now) {
  int min(Object? hm) => int.parse('$hm'.substring(0, 2)) * 60 + int.parse('$hm'.substring(3, 5));
  final i = rows.indexWhere((r) => r['date'] == isoDate(now));
  if (i < 0) return null;
  final at = now.hour * 60 + now.minute;
  for (final k in ['sehri', 'iftar']) {
    if (min(rows[i][k]) > at) return (k, min(rows[i][k]) - at);
  }
  return i + 1 < rows.length ? ('sehri', min(rows[i + 1]['sehri']) + 1440 - at) : null;
}

/// '18:07'.
String isoTime(DateTime d) => '${d.hour.toString().padLeft(2, '0')}:${d.minute.toString().padLeft(2, '0')}';

/// '18:07' as "6:07pm".
String fastClock(Object? hm) => clockTime('2000-01-01 $hm');

/// "Expected" or "Confirmed" beside an Islamic date.
class MoonTag extends StatelessWidget {
  final bool confirmed;
  final bool isUr;
  const MoonTag({super.key, required this.confirmed, required this.isUr});

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final c = confirmed ? disAccent(context) : (dark ? const Color(0xFFFBBF24) : const Color(0xFF92400E));
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 1),
      decoration: BoxDecoration(color: (confirmed ? c : DisColors.amber).withValues(alpha: 0.14), borderRadius: BorderRadius.circular(10)),
      child: Text(
        confirmed ? (isUr ? 'تصدیق شدہ' : 'Confirmed') : (isUr ? 'متوقع' : 'Expected'),
        style: TextStyle(color: c, fontWeight: FontWeight.w700, fontSize: 12),
      ),
    );
  }
}

/// Sehri and iftar: today with what is left, and the whole month.
class RamadanScreen extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  const RamadanScreen({super.key, required this.api, required this.isUr});

  @override
  State<RamadanScreen> createState() => _RamadanScreenState();
}

class _RamadanScreenState extends State<RamadanScreen> {
  Map<String, dynamic>? _data;
  String _fiqh = 'hanafi';
  bool _saved = false, _loading = true;
  late final Timer _tick;

  @override
  void initState() {
    super.initState();
    _tick = Timer.periodic(const Duration(seconds: 30), (_) => setState(() {}));
    _load();
  }

  @override
  void dispose() {
    _tick.cancel();
    super.dispose();
  }

  Future<void> _load() async {
    final fiqh = (await SharedPreferences.getInstance()).getString('dis_fiqh') ?? 'hanafi';
    final r = await loadRamadan(widget.api);
    if (!mounted) return;
    setState(() {
      _fiqh = fiqh;
      _data = r.data;
      _saved = r.saved;
      _loading = false;
    });
  }

  Future<void> _choose(String f) async {
    setState(() => _fiqh = f);
    await (await SharedPreferences.getInstance()).setString('dis_fiqh', f);
    fiqhChosen.value = f;
  }

  Widget _big(String label, Object? time) => Expanded(
        child: Container(
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(color: disAccent(context).withValues(alpha: 0.1), borderRadius: BorderRadius.circular(12)),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: Theme.of(context).textTheme.bodySmall),
              FittedBox(fit: BoxFit.scaleDown, child: Text(fastClock(time), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800))),
            ],
          ),
        ),
      );

  Widget? _now(List<Map<String, dynamic>> rows, Map<String, dynamic> d) {
    final ur = widget.isUr;
    final now = pakistanNow();
    final i = rows.indexWhere((r) => r['date'] == isoDate(now));
    if (i >= 0) {
      final next = fastNext(rows, now);
      // after iftar, tomorrow's fast is the one to plan
      final late = i + 1 < rows.length && '${rows[i]['iftar']}'.compareTo(isoTime(now)) <= 0;
      final fast = rows[late ? i + 1 : i];
      final word = late ? (ur ? 'کل' : 'Tomorrow') : (ur ? 'آج' : 'Today');
      String left((String, int) n) {
        final h = n.$2 ~/ 60, m = n.$2 % 60;
        final what = n.$1 == 'sehri' ? (ur ? 'ختم سحری' : 'Sehri ends') : (ur ? 'افطار' : 'Iftar');
        return ur ? '$what میں ${h > 0 ? '$h گھنٹے ' : ''}$m منٹ' : '$what in ${h > 0 ? '$h h ' : ''}$m min';
      }

      return FormPart(
        fast['day'] == null ? word : (ur ? '$word، ${fast['day']} رمضان' : '$word, ${fast['day']} Ramadan'),
        children: [
          if (d['confirmed'] != true) MoonTag(confirmed: false, isUr: ur),
          Row(children: [_big(ur ? 'ختم سحری' : 'Sehri ends', fast['sehri']), const SizedBox(width: 12), _big(ur ? 'افطار' : 'Iftar', fast['iftar'])]),
          if (next != null) Text(left(next), style: const TextStyle(fontWeight: FontWeight.w700)),
        ],
      );
    }
    final n = daysUntil('${d['starts']}');
    if (n > 0) {
      return FormPart(
        n == 1 ? (ur ? 'رمضان کل سے شروع ہوگا' : 'Ramadan begins tomorrow') : (ur ? 'رمضان $n دن بعد شروع ہوگا' : 'Ramadan begins in $n days'),
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [Text(fullDate('${d['starts']}', ur)), MoonTag(confirmed: d['confirmed'] == true, isUr: ur)],
          ),
        ],
      );
    }
    return daysUntil('${d['ends']}') == 0 && d['eid'] == true ? FormPart(ur ? 'عید مبارک' : 'Eid Mubarak', children: const []) : null;
  }

  Widget _table(List<Map<String, dynamic>> rows) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final today = isoDate(pakistanNow());
    Widget cell(String s, {bool head = false, bool bold = false}) => Padding(
          padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 9),
          child: Text(s, style: head ? theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant) : TextStyle(fontSize: 14, fontWeight: bold ? FontWeight.w800 : FontWeight.w500)),
        );
    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.2,
      child: Table(
        columnWidths: const {0: FlexColumnWidth(0.6), 1: FlexColumnWidth(1.7), 2: FlexColumnWidth(1.2), 3: FlexColumnWidth(1.1)},
        defaultVerticalAlignment: TableCellVerticalAlignment.middle,
        children: [
          TableRow(children: [cell(ur ? 'روزہ' : 'Day', head: true), cell(ur ? 'تاریخ' : 'Date', head: true), cell(ur ? 'ختم سحری' : 'Sehri ends', head: true), cell(ur ? 'افطار' : 'Iftar', head: true)]),
          for (final r in rows)
            TableRow(
              decoration: BoxDecoration(
                color: r['date'] == today ? disAccent(context).withValues(alpha: 0.12) : null,
                border: Border(top: BorderSide(color: theme.dividerColor.withValues(alpha: 0.4))),
              ),
              children: [
                for (final s in ['${r['day'] ?? '–'}', '${weekdayName(_day('${r['date']}').weekday, ur, short: true)} ${_day('${r['date']}').day} ${monthName('${r['date']}', ur).split(' ').first}', fastClock(r['sehri']), fastClock(r['iftar'])])
                  cell(s, bold: r['date'] == today),
              ],
            ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.5);
    final d = _data;
    final rows = fastRows(d, _fiqh);
    final open = d != null && d['open'] == true && daysUntil('${d['ends']}') >= 0;
    final now = open ? _now(rows, d) : null;
    Widget message(String s) => Padding(padding: const EdgeInsets.symmetric(vertical: 48, horizontal: 16), child: Text(s, textAlign: TextAlign.center, style: const TextStyle(height: 1.5)));
    final module = ModuleScope.of(context) != null;
    final body = _loading
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: EdgeInsets.fromLTRB(16, module ? 12 : 4, 16, module ? 84 : 28),
                children: [
                  if (!open)
                    d != null && daysUntil('${d['starts']}') > 0
                        ? message(ur
                            ? 'رمضان ${fullDate('${d['starts']}', ur)} کے قریب متوقع ہے۔ اوقات 30 دن پہلے یہاں آ جائیں گے۔'
                            : 'Ramadan is expected around ${fullDate('${d['starts']}', ur)}. The times appear here 30 days before.')
                        : message(ur ? 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کرنے کے لیے نیچے کھینچیں۔' : 'No internet connection. Pull down to try again.')
                  else ...[
                    if (_saved) ...[
                      Text(ur ? 'محفوظ شدہ نقل۔ اوقات بدل چکے ہو سکتے ہیں۔' : 'Saved copy. The times may have changed.', style: muted),
                      const SizedBox(height: 8),
                    ],
                    Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      children: [
                        for (final f in ['hanafi', 'jafaria', 'ahle_hadith'])
                          ChoiceChip(
                            label: Text(fiqhName(f, ur)),
                            selected: f == _fiqh,
                            showCheckmark: false,
                            labelStyle: TextStyle(fontWeight: FontWeight.w700, color: f == _fiqh ? theme.colorScheme.onPrimary : theme.colorScheme.onSurface),
                            selectedColor: theme.colorScheme.primary,
                            onSelected: (_) => _choose(f),
                          ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    if (now != null) ...[now, const SizedBox(height: 12)],
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Wrap(
                              spacing: 8,
                              runSpacing: 4,
                              crossAxisAlignment: WrapCrossAlignment.center,
                              children: [
                                Text(
                                  '${ur ? 'رمضان' : 'Ramadan'} ${d['year']} · ${fiqhName(_fiqh, ur)}',
                                  style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                                ),
                                MoonTag(confirmed: d['confirmed'] == true, isUr: ur),
                              ],
                            ),
                            const SizedBox(height: 8),
                            if (rows.isEmpty)
                              Text(ur ? 'اوقات ابھی دستیاب نہیں ہیں۔ تھوڑی دیر بعد دوبارہ کوشش کریں۔' : 'The times are not available right now. Please try again later.')
                            else
                              _table(rows),
                            const SizedBox(height: 12),
                            if (rows.isNotEmpty && d['eid_confirmed'] != true) Text(ur ? 'آخری دن چاند پر منحصر ہے۔' : 'The last day depends on the moon.', style: muted),
                            Text(
                              ur
                                  ? 'یہ حسابی اوقات ہیں۔ فرق ہو تو اپنی مقامی مسجد یا امام بارگاہ کے وقت پر عمل کریں۔'
                                  : 'Calculated times. Please follow your local mosque or imambargah if it differs.',
                              style: muted,
                            ),
                          ],
                        ),
                      ),
                    ),
                  ],
                ],
              ),
            );
    if (module) return body;
    return Scaffold(
      appBar: AppBar(title: Text(ur ? 'رمضان کے اوقات' : 'Ramadan times', style: const TextStyle(fontWeight: FontWeight.w800))),
      body: body,
    );
  }
}
