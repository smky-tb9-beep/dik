import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/api_client.dart';
import '../services/offline_cache.dart';
import '../theme/dis_theme.dart';
import '../theme/module_style.dart';
import '../widgets/entry_form.dart';
import '../widgets/status_dot.dart';
import 'notices_screen.dart';
import 'ramadan_screen.dart';

/// One month with Islamic dates, public holidays and events in town.
class CalendarScreen extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final bool ramadanOpen;
  const CalendarScreen({super.key, required this.api, required this.isUr, this.ramadanOpen = false});

  @override
  State<CalendarScreen> createState() => _CalendarScreenState();
}

class _CalendarScreenState extends State<CalendarScreen> {
  String _day = isoDate(pakistanNow()); // the chosen day; its month is on the screen
  Map<String, dynamic>? _data;
  bool _saved = false, _failed = false;
  int _asked = 0;
  List<Map<String, dynamic>> _fasts = const [];
  String _fiqh = 'hanafi';

  String get _ym => _day.substring(0, 7);

  @override
  void initState() {
    super.initState();
    _load();
    if (widget.ramadanOpen) _loadFasts();
  }

  Future<void> _load() async {
    final ask = ++_asked, ym = _ym;
    final key = 'calendar_${widget.isUr ? 'ur' : 'en'}_$ym';
    Map<String, dynamic>? data;
    var saved = false;
    try {
      data = await widget.api.calendar(ym);
      if (data['month'] == ym) await OfflineCache.save(key, data);
    } catch (_) {
      data = (await OfflineCache.load(key))?.data;
      saved = data != null;
    }
    if (!mounted || ask != _asked) return; // another month was asked for since
    setState(() {
      _data = data?['month'] == ym ? data : null;
      _saved = saved;
      _failed = _data == null;
    });
  }

  Future<void> _loadFasts() async {
    final fiqh = (await SharedPreferences.getInstance()).getString('dis_fiqh') ?? 'hanafi';
    final r = await loadRamadan(widget.api);
    if (!mounted) return;
    setState(() {
      _fiqh = fiqh;
      _fasts = fastRows(r.data, fiqh);
    });
  }

  void _open(String ymd) {
    final same = ymd.substring(0, 7) == _ym;
    setState(() {
      _day = ymd;
      if (!same) {
        _data = null;
        _failed = false;
      }
    });
    if (!same) _load();
  }

  void _move(int by) {
    final m = DateTime.utc(int.parse(_ym.substring(0, 4)), int.parse(_ym.substring(5)) + by);
    final today = isoDate(pakistanNow());
    final first = isoDate(m);
    _open(today.startsWith(first.substring(0, 7)) ? today : first);
  }

  Future<void> _openEvent(Object? id) async {
    final ur = widget.isUr;
    final bar = ScaffoldMessenger.of(context);
    try {
      final n = await widget.api.notice(id as int);
      if (mounted) openNotice(context, n, widget.api, ur);
    } catch (e) {
      bar.showSnackBar(SnackBar(content: Text(e is ApiException ? e.message : (ur ? 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کریں۔' : 'No internet connection. Please try again.'))));
    }
  }

  bool get _dark => Theme.of(context).brightness == Brightness.dark;
  Color get _islamic => disAccent(context);
  Color get _holiday => _dark ? const Color(0xFFF87171) : DisColors.danger;
  Color get _event => _dark ? const Color(0xFF60A5FA) : DisColors.blue;

  Widget _dot(Color c, [double size = 6]) => Container(width: size, height: size, decoration: BoxDecoration(color: c, shape: BoxShape.circle));

  Widget _cell(String ymd, Map<String, dynamic>? d) {
    final theme = Theme.of(context);
    final today = ymd == isoDate(pakistanNow()), chosen = ymd == _day;
    final names = [if (d?['islamic'] != null) d!['islamic'], ...?d?['holidays'] as List?, for (final e in d?['events'] as List? ?? const []) (e as Map)['title']];
    return Semantics(
      button: true,
      selected: chosen,
      label: [fullDate(ymd, widget.isUr), if (d != null) d['hijri'], ...names].join(widget.isUr ? '، ' : ', '),
      excludeSemantics: true,
      child: InkWell(
        key: ValueKey(ymd),
        borderRadius: BorderRadius.circular(10),
        onTap: () => _open(ymd),
        child: Container(
          height: 58,
          decoration: BoxDecoration(
            color: chosen ? _islamic.withValues(alpha: 0.14) : null,
            borderRadius: BorderRadius.circular(10),
            border: today ? Border.all(color: _islamic, width: 1.5) : null,
          ),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Text('${int.parse(ymd.substring(8))}', maxLines: 1, softWrap: false, style: TextStyle(fontSize: 15, height: 1.2, fontWeight: FontWeight.w700, color: today ? _islamic : null)),
              Text('${d?['hijri_day'] ?? ''}', maxLines: 1, softWrap: false, style: TextStyle(fontSize: 11, height: 1.3, color: theme.colorScheme.onSurfaceVariant)),
              SizedBox(
                height: 8,
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  spacing: 3,
                  children: [
                    if (d?['islamic'] != null) _dot(_islamic),
                    if ((d?['holidays'] as List? ?? const []).isNotEmpty) _dot(_holiday),
                    if ((d?['events'] as List? ?? const []).isNotEmpty) _dot(_event),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _month(Map<String, Map<String, dynamic>> days) {
    final ur = widget.isUr;
    final first = DateTime.parse('$_ym-01T00:00:00Z');
    final count = DateTime.utc(first.year, first.month + 1, 0).day;
    final lead = first.weekday - 1;
    final muted = TextStyle(fontSize: 11, color: Theme.of(context).colorScheme.onSurfaceVariant);
    return MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.2,
      child: Column(
        children: [
          Row(
            children: [
              for (var w = 1; w <= 7; w++)
                Expanded(child: FittedBox(fit: BoxFit.scaleDown, child: Text(weekdayName(w, ur, short: true), style: muted))),
            ],
          ),
          const SizedBox(height: 4),
          for (var start = 1 - lead; start <= count; start += 7)
            Row(
              children: [
                for (var i = start; i < start + 7; i++)
                  Expanded(child: i < 1 || i > count ? const SizedBox(height: 58) : _cell('$_ym-${'$i'.padLeft(2, '0')}', days['$_ym-${'$i'.padLeft(2, '0')}'])),
              ],
            ),
        ],
      ),
    );
  }

  /// "Tomorrow" in the times of a saved copy was written on the day it was saved.
  String _eventLine(Map e) => [if (_data?['today'] == isoDate(pakistanNow())) '${e['when'] ?? ''}', '${e['place'] ?? ''}'].where((s) => s.isNotEmpty).join(' · ');

  Widget _chosen(Map<String, dynamic>? d) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant);
    final past = _day.compareTo(isoDate(pakistanNow())) < 0;
    final fast = _fasts.where((r) => r['date'] == _day).firstOrNull;
    Widget item(Color c, String kind, List<Widget> lines) => Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(padding: const EdgeInsets.only(top: 5), child: _dot(c, 8)),
            const SizedBox(width: 10),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(kind, style: muted), ...lines])),
          ],
        );
    Text bold(String s) => Text(s, style: const TextStyle(fontWeight: FontWeight.w700, height: 1.4));
    final items = [
      if (d?['islamic'] != null) item(_islamic, ur ? 'اسلامی دن' : 'Islamic day', [bold('${d!['islamic']}')]),
      for (final h in d?['holidays'] as List? ?? const []) item(_holiday, ur ? 'سرکاری چھٹی' : 'Public holiday', [bold('$h')]),
      for (final e in d?['events'] as List? ?? const [])
        InkWell(
          onTap: () => _openEvent((e as Map)['id']),
          child: Row(
            children: [
              Expanded(child: item(_event, ur ? 'شہر میں تقریب' : 'Event in town', [bold('${(e as Map)['title']}'), if (_eventLine(e).isNotEmpty) Text(_eventLine(e), style: muted)])),
              Icon(Icons.chevron_right_rounded, color: theme.colorScheme.onSurfaceVariant),
            ],
          ),
        ),
      if (fast != null)
        item(_islamic, '${ur ? 'رمضان، ' : 'Ramadan, '}${fiqhName(_fiqh, ur)}', [
          bold('${ur ? 'ختم سحری' : 'Sehri ends'} ${fastClock(fast['sehri'])}'),
          bold('${ur ? 'افطار' : 'Iftar'} ${fastClock(fast['iftar'])}'),
        ]),
    ];
    return FormPart(
      '${weekdayName(DateTime.parse('${_day}T00:00:00Z').weekday, ur)}${ur ? '، ' : ', '}${fullDate(_day, ur)}',
      children: [
        if (d != null)
          Wrap(
            spacing: 8,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text('${d['hijri']}', style: muted?.copyWith(fontSize: 14)),
              if (d['tag'] == 'confirmed' || (d['tag'] != null && !past)) MoonTag(confirmed: d['tag'] == 'confirmed', isUr: ur),
            ],
          ),
        ...items,
        if (d != null && items.isEmpty) Text(ur ? 'اس دن کے لیے کچھ درج نہیں ہے۔' : 'Nothing listed for this day.', style: muted),
      ],
    );
  }

  Widget _coming(Map x) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final n = daysUntil('${x['date']}');
    final when = n == 0 ? (ur ? 'آج' : 'Today') : (n == 1 ? (ur ? 'کل' : 'Tomorrow') : (ur ? '$n دن بعد' : 'In $n days'));
    return InkWell(
      onTap: () => _open('${x['date']}'),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('${x['name']}', style: const TextStyle(fontWeight: FontWeight.w700, height: 1.4)),
                  Wrap(
                    spacing: 8,
                    runSpacing: 2,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      Text(fullDate('${x['date']}', ur), style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
                      if (x['tag'] != null) MoonTag(confirmed: x['tag'] == 'confirmed', isUr: ur),
                    ],
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            Text(when, style: const TextStyle(fontWeight: FontWeight.w600)),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.5);
    final days = {for (final d in _data?['days'] as List? ?? const []) '${(d as Map)['date']}': Map<String, dynamic>.from(d)};
    final coming = [for (final x in _data?['coming'] as List? ?? const []) if (daysUntil('${(x as Map)['date']}') >= 0) x];
    final today = isoDate(pakistanNow());
    final module = ModuleScope.of(context) != null;
    final body = RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(16, module ? 12 : 4, 16, module ? 84 : 28),
          children: [
            if (module && _day != today)
              Align(
                alignment: AlignmentDirectional.centerEnd,
                child: TextButton(onPressed: () => _open(today), style: TextButton.styleFrom(foregroundColor: disAccent(context)), child: Text(ur ? 'آج' : 'Today')),
              ),
            if (widget.ramadanOpen && !module) ...[
              FilledButton.icon(
                style: disPrimaryButton(context),
                onPressed: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => RamadanScreen(api: widget.api, isUr: ur))).then((_) => _loadFasts()),
                icon: const Icon(Icons.nights_stay_outlined, size: 19),
                label: Text(ur ? 'رمضان کے اوقات' : 'Ramadan times'),
              ),
              const SizedBox(height: 12),
            ],
            if (_saved) ...[
              Text(ur ? 'محفوظ شدہ نقل۔ تاریخیں اور تقریبات بدل چکی ہو سکتی ہیں۔' : 'Saved copy. Dates and events may have changed.', style: muted),
              const SizedBox(height: 8),
            ],
            Card(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(10, 10, 10, 14),
                child: Column(
                  children: [
                    Row(
                      children: [
                        IconButton(tooltip: ur ? 'پچھلا مہینہ' : 'Previous month', onPressed: () => _move(-1), icon: const Icon(Icons.chevron_left_rounded)),
                        Expanded(
                          child: Column(
                            children: [
                              Text('${_data?['title'] ?? monthName(_ym, ur)}', textAlign: TextAlign.center, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                              Text('${_data?['hijri'] ?? ''}', textAlign: TextAlign.center, style: muted),
                            ],
                          ),
                        ),
                        IconButton(tooltip: ur ? 'اگلا مہینہ' : 'Next month', onPressed: () => _move(1), icon: const Icon(Icons.chevron_right_rounded)),
                      ],
                    ),
                    const SizedBox(height: 8),
                    _month(days),
                    const SizedBox(height: 10),
                    if (_failed)
                      Column(
                        children: [
                          Text(ur ? 'انٹرنیٹ نہیں ہے۔ اسلامی تاریخیں اور چھٹیاں نہیں دکھائی جا سکتیں۔' : 'No internet connection. Islamic dates and holidays cannot be shown.', textAlign: TextAlign.center, style: muted),
                          TextButton(onPressed: _load, child: Text(ur ? 'دوبارہ کوشش کریں' : 'Try again')),
                        ],
                      )
                    else
                      Wrap(
                        spacing: 14,
                        runSpacing: 4,
                        children: [
                          for (final (c, s) in [(_islamic, ur ? 'اسلامی دن' : 'Islamic day'), (_holiday, ur ? 'سرکاری چھٹی' : 'Public holiday'), (_event, ur ? 'شہر میں تقریب' : 'Event in town')])
                            Row(mainAxisSize: MainAxisSize.min, spacing: 6, children: [_dot(c, 8), Flexible(child: Text(s, style: muted))]),
                        ],
                      ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),
            _chosen(days[_day]),
            if (coming.isNotEmpty) ...[
              const SizedBox(height: 12),
              FormPart(ur ? 'آنے والے دن' : 'Coming up', children: [for (final x in coming) _coming(x)]),
            ],
            const SizedBox(height: 12),
            Text(
              ur
                  ? 'متوقع اسلامی تاریخیں چاند کے حساب سے ایک دن بدل سکتی ہیں۔ رویت ہلال کے اعلان کے بعد ان کی تصدیق ہوتی ہے۔'
                  : 'Expected Islamic dates can change by a day with the moon. They are confirmed after the Ruet-e-Hilal announcement.',
              style: muted,
            ),
          ],
        ),
    );
    return module ? body : Scaffold(
      appBar: AppBar(
        title: Text(ur ? 'کیلنڈر' : 'Calendar', style: const TextStyle(fontWeight: FontWeight.w800)),
        actions: [if (_day != today) TextButton(onPressed: () => _open(today), child: Text(ur ? 'آج' : 'Today'))],
      ),
      body: body,
    );
  }
}
