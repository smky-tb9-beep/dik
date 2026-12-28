import 'dart:math';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:url_launcher/url_launcher.dart';
import '../services/api_client.dart';
import '../services/offline_cache.dart';
import '../theme/dis_theme.dart';
import '../theme/module_style.dart';
import '../widgets/module_frame.dart';
import '../widgets/entry_form.dart';
import '../widgets/post_pictures.dart';
import '../widgets/status_dot.dart';

/// The same limits as src/mandi.php on the server. Checked here too, because a saved copy gets older without internet.
const rateWarnDays = 2;
const rateMaxDays = 7;

const _groups = {
  'veg': ('Vegetables', 'سبزیاں'),
  'fruit': ('Fruit', 'پھل'),
  'grocery': ('Grocery', 'کریانہ'),
  'meat': ('Meat, milk and eggs', 'گوشت، دودھ اور انڈے'),
};

String _listName(String list, bool ur) =>
    list == 'whole' ? (ur ? 'سبزی منڈی (تھوک)' : 'Sabzi Mandi (wholesale)') : (ur ? 'دکان کی قیمتیں' : 'Shop prices');
String _name(Map<String, dynamic> i, bool ur) => '${i[ur ? 'name_ur' : 'name_en'] ?? ''}';
String _unit(Map<String, dynamic> i, bool ur) => '${i[ur ? 'unit_ur' : 'unit_en'] ?? ''}';
String _per(Map<String, dynamic> i, bool ur) => ur ? 'فی ${_unit(i, ur)}' : 'per ${_unit(i, ur)}';
String _rs(Object? range, bool ur) => ur ? '${ltr(range)} روپے' : 'Rs ${ltr(range)}';
String _problem(Object e, bool ur) =>
    e is ApiException ? e.message : (ur ? 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کریں۔' : 'No internet connection. Please try again.');
List<Map<String, dynamic>> _rows(Object? items) => (items as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();

/// Days from a rate's day to today, in Pakistan time.
int rateAge(Object? ymd) {
  final now = pakistanNow();
  final d = DateTime.tryParse('${ymd}T00:00:00Z');
  return d == null ? 9999 : DateTime.utc(now.year, now.month, now.day).difference(d).inDays;
}

String _ago(int days, bool ur) => switch (days) {
      <= 0 => ur ? 'آج' : 'Today',
      1 => ur ? 'کل' : 'Yesterday',
      _ => ur ? '$days دن پہلے' : '$days days ago',
    };

String _updated(String date, bool ur) => rateAge(date) <= 0
    ? (ur ? 'آج تازہ ہوئے' : 'Updated today')
    : (ur ? 'آخری بار ${dayName(date, ur)} کو تازہ ہوئے' : 'Last updated ${dayName(date, ur)}');

/// One list of [data] without prices older than 7 days.
({String? date, List<Map<String, dynamic>> items, String share}) rateList(Map<String, dynamic>? data, String list) {
  final l = data?[list] as Map? ?? const {};
  return (date: l['date'] as String?, items: _rows(l['items']).where((i) => rateAge(i['date']) <= rateMaxDays).toList(), share: '${l['share'] ?? ''}');
}

/// For the home page: the prices of the newest day of the shop list, or else of the wholesale list. Empty when all are old.
({String? date, List<Map<String, dynamic>> items}) homeRates(Map<String, dynamic>? data) {
  for (final k in ['shop', 'whole']) {
    final l = rateList(data, k);
    if (l.items.isNotEmpty) return (date: l.date, items: l.items.where((i) => i['date'] == l.date).take(6).toList());
  }
  return (date: null, items: const []);
}

String homeRatesTitle(String date, bool ur) => rateAge(date) <= 0
    ? (ur ? 'آج کے منڈی ریٹ' : 'Today\'s mandi rates')
    : (ur ? 'منڈی ریٹ، ${dayName(date, ur)}' : 'Mandi rates, ${dayName(date, ur)}');

class _Change extends StatelessWidget {
  final num? change;
  final bool isUr;
  const _Change(this.change, this.isUr);

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final c = change;
    final grey = Theme.of(context).colorScheme.onSurfaceVariant;
    if (c == null || c == 0) {
      return Text(
        c == null ? (isUr ? 'پہلی قیمت' : 'First price') : (isUr ? 'وہی قیمت' : 'Same'),
        style: TextStyle(fontSize: 12.5, color: grey),
      );
    }
    final n = _money(c.abs().toDouble());
    return Text(
      c > 0 ? (isUr ? '▲ $n روپے مہنگا' : '▲ Up Rs $n') : (isUr ? '▼ $n روپے سستا' : '▼ Down Rs $n'),
      style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600, color: c > 0 ? (dark ? const Color(0xFFFCA5A5) : const Color(0xFF8A1F1F)) : disAccent(context)),
    );
  }
}

/// 1850 as "1,850"; 12.5 stays "12.5".
String _money(double v) {
  final s = v.toStringAsFixed(2).replaceFirst(RegExp(r'\.?0+$'), '').split('.');
  final whole = s[0].replaceAllMapped(RegExp(r'(\d)(?=(\d{3})+$)'), (m) => '${m[1]},');
  return s.length > 1 ? '$whole.${s[1]}' : whole;
}

class _Warn extends StatelessWidget {
  final Widget child;
  const _Warn(this.child);

  @override
  Widget build(BuildContext context) => Material(
        color: DisColors.amber.withValues(alpha: Theme.of(context).brightness == Brightness.dark ? 0.16 : 0.1),
        borderRadius: BorderRadius.circular(14),
        child: Container(width: double.infinity, padding: const EdgeInsets.all(14), child: child),
      );
}

class _ListPicker extends StatelessWidget {
  final String list;
  final bool isUr;
  final ValueChanged<String> onPick;
  const _ListPicker({required this.list, required this.isUr, required this.onPick});

  @override
  Widget build(BuildContext context) => SegmentedButton<String>(
        showSelectedIcon: false,
        segments: [
          for (final k in ['shop', 'whole']) ButtonSegment(value: k, label: Text(_listName(k, isUr), textAlign: TextAlign.center, style: const TextStyle(fontSize: 13))),
        ],
        selected: {list},
        onSelectionChanged: (s) => onPick(s.first),
      );
}

/// The Mandi part of Community: both lists, with search.
class RatesTab extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  const RatesTab({super.key, required this.api, required this.isUr});

  @override
  State<RatesTab> createState() => _RatesTabState();
}

/// Goes up after prices or the photo were saved, so an open list loads again.
final _ratesSaved = ValueNotifier(0);

class _RatesTabState extends State<RatesTab> {
  Map<String, dynamic>? _data;
  bool _loading = true;
  bool _offline = false;
  late String _list = ModuleScope.read(context)?.sub == 'whole' ? 'whole' : 'shop';
  late String _q = ModuleScope.read(context)?.q ?? '';
  late final _search = TextEditingController(text: _q);

  @override
  void initState() {
    super.initState();
    _ratesSaved.addListener(_load);
    _load();
  }

  @override
  void didUpdateWidget(covariant RatesTab old) {
    super.didUpdateWidget(old);
    if (old.isUr != widget.isUr) _load(); // the text to share comes from the server
  }

  @override
  void dispose() {
    _ratesSaved.removeListener(_load);
    _search.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    Map<String, dynamic>? data;
    var offline = false;
    try {
      data = await widget.api.rates();
      await OfflineCache.save('rates', data);
    } catch (_) {
      offline = true;
      data = (await OfflineCache.load('rates'))?.data;
    }
    if (!mounted) return;
    setState(() {
      _data = data ?? _data;
      _offline = offline;
      _loading = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    if (ModuleScope.of(context) == null) return _body(context, false);
    return ModuleFrame(
      isUr: ur,
      search: _search,
      searchHint: ur ? 'چیز تلاش کریں' : 'Search an item',
      onSearch: (v) => setState(() => _q = v),
      submenu: [for (final k in ['shop', 'whole']) (k, _listName(k, ur), null)],
      selected: _list,
      onSelect: (v) => setState(() => _list = v),
      child: _body(context, true),
    );
  }

  Widget _body(BuildContext context, bool module) {
    final ur = widget.isUr;
    if (_loading) return const Center(child: CircularProgressIndicator());
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.4);
    final l = rateList(_data, _list);
    final q = _q.trim().toLowerCase();
    final found = l.items.where((i) => '${i['name_en']} ${i['name_ur']}'.toLowerCase().contains(q)).toList();
    final photo = _list == 'shop' ? (_data?['photo'] as Map?) : null;
    final age = rateAge(l.date);
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: module ? const EdgeInsets.fromLTRB(16, 8, 16, moduleListEnd) : const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          if (!module) _ListPicker(list: _list, isUr: ur, onPick: (v) => setState(() => _list = v)),
          if (!module) const SizedBox(height: 12),
          if (l.items.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 48, horizontal: 16),
              child: Column(
                children: [
                  Icon(Icons.store_mall_directory_outlined, size: 40, color: disAccent(context)),
                  const SizedBox(height: 12),
                  Text(
                    l.date != null
                        ? (ur ? '${dayName(l.date!, ur)} کے بعد نئے نرخ نہیں آئے۔' : 'No new rates since ${dayName(l.date!, ur)}.')
                        : _offline
                            ? (ur ? 'انٹرنیٹ نہیں ہے۔ تازہ کرنے کے لیے نیچے کھینچیں۔' : 'No internet connection. Pull down to try again.')
                            : (ur ? 'ابھی نرخ درج نہیں کیے گئے۔' : 'Rates have not been added yet.'),
                    textAlign: TextAlign.center,
                  ),
                ],
              ),
            )
          else ...[
            Row(
              children: [
                Expanded(child: Text('${_updated(l.date!, ur)}${_offline ? (ur ? ' · آف لائن' : ' · Offline') : ''}', style: small)),
                IconButton(
                  tooltip: ur ? 'واٹس ایپ پر شیئر کریں' : 'Share on WhatsApp',
                  icon: const Icon(Icons.share_outlined, size: 20),
                  onPressed: l.share.isEmpty ? null : () => launchUrl(Uri.https('wa.me', '/', {'text': l.share}), mode: LaunchMode.externalApplication),
                ),
              ],
            ),
            if (age >= rateWarnDays) ...[
              _Warn(Text(ur ? 'یہ نرخ $age دن پرانے ہیں۔ قیمتیں بدل چکی ہو سکتی ہیں۔' : 'These rates are $age days old. Prices may have changed.', style: const TextStyle(height: 1.4))),
              const SizedBox(height: 12),
            ],
            if (!module) TextField(
              controller: _search,
              decoration: InputDecoration(hintText: ur ? 'چیز تلاش کریں' : 'Search an item', prefixIcon: const Icon(Icons.search_rounded, size: 20)),
              onChanged: (v) => setState(() => _q = v),
            ),
            const SizedBox(height: 10),
            Text(
              _list == 'whole'
                  ? (ur ? 'سبزی منڈی میں بولی کی قیمتیں، زیادہ مقدار کے لیے۔' : 'Auction prices at the Sabzi Mandi, for large amounts.')
                  : (ur ? 'دکانوں کے سرکاری نرخ نامے سے۔' : 'From the official price list for shops.'),
              style: small,
            ),
            if (photo != null && rateAge(photo['date']) <= rateMaxDays)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: TextButton(
                  style: TextButton.styleFrom(padding: EdgeInsets.zero),
                  onPressed: () => openPicture(context, widget.api, '${photo['file']}'),
                  child: Text(ur ? '${dayName('${photo['date']}', ur)} کا نرخ نامہ دیکھیں' : 'See the list of ${dayName('${photo['date']}', ur)}'),
                ),
              ),
            for (final g in _groups.entries)
              if (found.any((i) => i['group'] == g.key)) ...[
                Padding(
                  padding: const EdgeInsets.fromLTRB(2, 14, 2, 8),
                  child: Text(ur ? g.value.$2 : g.value.$1, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                ),
                Card(
                  clipBehavior: Clip.antiAlias,
                  child: Column(
                    children: [
                      for (final (n, i) in found.where((i) => i['group'] == g.key).indexed) ...[if (n > 0) const Divider(height: 1), _row(i, l.date!, ur)],
                    ],
                  ),
                ),
              ],
            if (found.isEmpty) Padding(padding: const EdgeInsets.all(24), child: Text(ur ? 'اس نام کی کوئی چیز نہیں۔' : 'No item with this name.', textAlign: TextAlign.center)),
            if (_list == 'shop')
              Padding(
                padding: const EdgeInsets.only(top: 14),
                child: Text(ur ? 'کیا دکاندار زیادہ مانگ رہا ہے؟ اسے سرکاری نرخ نامہ دکھائیں۔' : 'Is a shop asking for more? Show the shopkeeper the official list.', style: small),
              ),
          ],
        ],
      ),
    );
  }

  Widget _row(Map<String, dynamic> i, String newest, bool ur) {
    final grey = Theme.of(context).colorScheme.onSurfaceVariant;
    return InkWell(
      onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => RateItemScreen(api: widget.api, isUr: ur, id: i['id'] as int, data: _data!))),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(_name(i, ur), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                  Text.rich(
                    TextSpan(
                      text: _per(i, ur),
                      children: [
                        if (i['date'] != newest)
                          TextSpan(
                            text: ' · ${_ago(rateAge(i['date']), ur)}',
                            style: TextStyle(fontWeight: FontWeight.w700, color: Theme.of(context).brightness == Brightness.dark ? const Color(0xFFFBBF24) : const Color(0xFF92400E)),
                          ),
                      ],
                    ),
                    style: TextStyle(fontSize: 12.5, color: grey),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 12),
            Column(
              crossAxisAlignment: CrossAxisAlignment.end,
              children: [
                Text(_rs(i['range'], ur), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 15.5)),
                _Change(i['change'] as num?, ur),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// One item: its price on both lists and the last 30 days of each.
class RateItemScreen extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final int id;

  /// Both lists, as the Mandi part has them.
  final Map<String, dynamic> data;
  const RateItemScreen({super.key, required this.api, required this.isUr, required this.id, required this.data});

  @override
  State<RateItemScreen> createState() => _RateItemScreenState();
}

class _RateItemScreenState extends State<RateItemScreen> {
  Map<String, dynamic>? _history;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final h = await widget.api.rateHistory(widget.id);
      if (mounted) setState(() => _history = h);
    } catch (_) {
      if (mounted) setState(() => _failed = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.4);
    final now = {
      for (final k in ['shop', 'whole'])
        for (final i in rateList(widget.data, k).items)
          if (i['id'] == widget.id) k: i,
    };
    return Scaffold(
      appBar: AppBar(title: Text(now.isEmpty ? '' : _name(now.values.first, ur), style: const TextStyle(fontWeight: FontWeight.w800))),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
        children: [
          for (final MapEntry(key: k, value: i) in now.entries) ...[
            FormPart(
              '${_listName(k, ur)}${ur ? '،' : ','} ${_per(i, ur)}',
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(_rs(i['range'], ur), style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
                    _Change(i['change'] as num?, ur),
                    Text(_updated('${i['date']}', ur), style: small),
                  ],
                ),
                if (_rows(_history?[k]) case final days when days.length > 1) ...[
                  Text(ur ? 'پچھلے 30 دن' : 'The last 30 days', style: const TextStyle(fontWeight: FontWeight.w700)),
                  RateChart(days, isUr: ur),
                  Text(ur ? 'کم اور زیادہ قیمت کا درمیان، روپے ${_per(i, ur)}۔' : 'Middle of the lowest and highest price, in rupees ${_per(i, ur)}.', style: small),
                  Theme(
                    data: theme.copyWith(dividerColor: Colors.transparent),
                    child: ExpansionTile(
                      tilePadding: EdgeInsets.zero,
                      title: Text(ur ? 'اعداد دیکھیں' : 'See the numbers', style: TextStyle(fontSize: 14, fontWeight: FontWeight.w600, color: disAccent(context))),
                      children: [
                        for (final d in days.reversed)
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 5),
                            child: Row(
                              mainAxisAlignment: MainAxisAlignment.spaceBetween,
                              children: [Text(dayName('${d['date']}', ur)), Text(_rs(d['range'], ur), style: const TextStyle(fontWeight: FontWeight.w600))],
                            ),
                          ),
                      ],
                    ),
                  ),
                ],
              ],
            ),
            const SizedBox(height: 12),
          ],
          if (_failed) Text(ur ? 'پچھلی قیمتیں دیکھنے کے لیے انٹرنیٹ چاہیے۔' : 'Seeing earlier prices needs the internet.', textAlign: TextAlign.center, style: small),
        ],
      ),
    );
  }
}

/// A line through the middle prices, placed by date so that days without a price show as longer steps.
class RateChart extends StatelessWidget {
  final List<Map<String, dynamic>> days;
  final bool isUr;
  const RateChart(this.days, {super.key, required this.isUr});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final first = days.first, last = days.last;
    String at(Map<String, dynamic> d) => isUr ? '${dayName('${d['date']}', isUr)}: ${_rs(d['range'], isUr)}' : '${_rs(d['range'], isUr)} on ${dayName('${d['date']}', isUr)}';
    return Semantics(
      label: '${at(first)}${isUr ? '، ' : ', '}${at(last)}',
      child: SizedBox(
        height: 180,
        width: double.infinity,
        child: CustomPaint(
          painter: _ChartPainter(
            [for (final d in days) (DateTime.parse('${d['date']}T00:00:00Z'), (d['middle'] as num).toDouble())],
            dayName('${first['date']}', isUr),
            dayName('${last['date']}', isUr),
            isUr,
            disAccent(context),
            theme.dividerColor,
            theme.textTheme.bodySmall!.copyWith(color: theme.colorScheme.onSurfaceVariant, fontSize: 11.5),
          ),
        ),
      ),
    );
  }
}

/// Round steps (2, 5, 10, 20, 50…) that hold all values in about three parts.
({double low, double high, double step}) chartScale(List<double> v) {
  final low = v.reduce(min), high = v.reduce(max);
  final part = max(high - low, high / 10) / 3;
  final pow10 = pow(10, (log(part) / ln10).floor()).toDouble();
  final step = pow10 * (part / pow10 > 5 ? 10 : (part / pow10 > 2 ? 5 : 2));
  final a = (low / step).floor() * step, b = (high / step).ceil() * step;
  return (low: a, high: b == a ? b + step : b, step: step);
}

class _ChartPainter extends CustomPainter {
  final List<(DateTime, double)> points;
  final String from, to;
  final bool isUr;
  final Color line, grid;
  final TextStyle style;
  _ChartPainter(this.points, this.from, this.to, this.isUr, this.line, this.grid, this.style);

  @override
  void paint(Canvas canvas, Size size) {
    TextPainter label(String s) => TextPainter(text: TextSpan(text: s, style: style), textDirection: isUr ? TextDirection.rtl : TextDirection.ltr)..layout();
    final s = chartScale([for (final p in points) p.$2]);
    final marks = [for (var v = s.low; v <= s.high + s.step / 2; v += s.step) (v, label(_money(v)))];
    final left = marks.map((m) => m.$2.width).reduce(max) + 8;
    final bottom = size.height - 24, right = size.width - 6;
    double y(double v) => bottom - (v - s.low) / (s.high - s.low) * (bottom - 8);
    final days = points.last.$1.difference(points.first.$1).inDays;
    Offset at((DateTime, double) p) => Offset(left + p.$1.difference(points.first.$1).inDays / days * (right - left), y(p.$2));
    for (final (v, t) in marks) {
      canvas.drawLine(Offset(left, y(v)), Offset(right, y(v)), Paint()..color = grid);
      t.paint(canvas, Offset(left - 8 - t.width, y(v) - t.height / 2));
    }
    canvas.drawPath(
      Path()..addPolygon(points.map(at).toList(), false),
      Paint()
        ..color = line
        ..style = PaintingStyle.stroke
        ..strokeWidth = 2.5
        ..strokeJoin = StrokeJoin.round,
    );
    for (final p in points) {
      canvas.drawCircle(at(p), p == points.last ? 5 : 3, Paint()..color = line);
    }
    label(from).paint(canvas, Offset(left, bottom + 5));
    final end = label(to);
    end.paint(canvas, Offset(right - end.width, bottom + 5));
  }

  @override
  bool shouldRepaint(_ChartPainter old) => old.points != points || old.line != line || old.isUr != isUr;
}

/// Today's prices, entered by an admin or a helper. Both lists stay open side by side, so nothing typed is lost by switching.
class EnterRatesScreen extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  const EnterRatesScreen({super.key, required this.api, required this.isUr});

  @override
  State<EnterRatesScreen> createState() => _EnterRatesScreenState();
}

class _Entry {
  final Map<String, dynamic> item;
  final TextEditingController min, max;
  final key = GlobalKey();
  Map<String, dynamic>? doubt;
  bool sure = false;

  _Entry(this.item)
      : min = TextEditingController(text: '${(item['saved'] as Map?)?['min'] ?? ''}'),
        max = TextEditingController(text: '${(item['saved'] as Map?)?['max'] ?? ''}');

  /// What the server had when the form was opened; it uses this to leave other helpers' prices alone.
  String get was => '${(item['saved'] as Map?)?['min'] ?? ''}|${(item['saved'] as Map?)?['max'] ?? ''}';
  bool get changed => '${min.text.trim()}|${max.text.trim()}' != was;
}

class _EnterRatesScreenState extends State<EnterRatesScreen> {
  String _list = 'shop';
  String _date = '';
  String? _photo;
  final Map<String, List<_Entry>> _entries = {};
  String? _error;
  bool _busy = false;

  bool get _ur => widget.isUr;

  @override
  void initState() {
    super.initState();
    _open();
  }

  Future<void> _open() async {
    setState(() => _error = null);
    try {
      final got = await Future.wait([widget.api.ratesForm('shop'), widget.api.ratesForm('whole')]);
      if (mounted) setState(() => _apply({'shop': got[0], 'whole': got[1]}));
    } catch (e) {
      if (mounted) setState(() => _error = _problem(e, _ur));
    }
  }

  void _apply(Map<String, Map<String, dynamic>> forms) {
    for (final f in forms.entries) {
      _dispose(_entries[f.key]);
      _entries[f.key] = _rows(f.value['items']).map(_Entry.new).toList();
      _date = '${f.value['date']}';
    }
    if (forms['shop'] != null) _photo = forms['shop']!['photo'] as String?;
  }

  void _dispose(List<_Entry>? list) {
    for (final e in list ?? const <_Entry>[]) {
      e.min.dispose();
      e.max.dispose();
    }
  }

  @override
  void dispose() {
    _entries.values.forEach(_dispose);
    super.dispose();
  }

  void _say(String s) => ScaffoldMessenger.of(context)
    ..clearSnackBars()
    ..showSnackBar(SnackBar(content: Text(s)));

  Future<void> _save() async {
    FocusScope.of(context).unfocus();
    final list = _list;
    final rows = _entries[list]!;
    final changed = rows.where((e) => e.changed).toList();
    if (changed.isEmpty) {
      setState(() => _error = _ur ? 'کچھ نہیں بدلا۔ کم از کم ایک قیمت لکھیں۔' : 'Nothing was changed. Fill in at least one price.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final n = await widget.api.saveRates(_date, list, {
        for (final e in changed) '${e.item['id']}': {'min': e.min.text.trim(), 'max': e.max.text.trim(), 'was': e.was, if (e.sure) 'sure': '1'},
      });
      _ratesSaved.value++;
      if (mounted) _say(_ur ? 'محفوظ ہو گیا۔ تبدیل ہونے والی قیمتیں: $n۔ یہ سب کو نظر آ رہی ہیں۔' : 'Saved. Prices changed: $n. Everyone can see them.');
      for (final e in changed) {
        e.item['saved'] = {'min': e.min.text.trim(), 'max': e.max.text.trim()}; // what was typed is what the server has now
        e.doubt = null;
        e.sure = false;
      }
      final fresh = await widget.api.ratesForm(list);
      if (mounted) setState(() => _apply({list: fresh}));
    } catch (e) {
      if (!mounted) return;
      final doubt = e is ApiException ? e.data['doubt'] as Map? : null;
      final field = e is ApiException ? RegExp(r'\d+$').stringMatch('${e.data['field'] ?? ''}') : null;
      setState(() {
        _error = _problem(e, _ur);
        for (final r in rows) {
          final d = doubt?['${r.item['id']}'];
          r.doubt = d == null ? (r.sure ? r.doubt : null) : Map<String, dynamic>.from(d as Map);
        }
      });
      final first = rows.where((r) => doubt?.containsKey('${r.item['id']}') ?? '${r.item['id']}' == field).firstOrNull;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        final c = first?.key.currentContext;
        if (c != null) Scrollable.ensureVisible(c, alignment: 0.2);
      });
    }
    if (mounted) setState(() => _busy = false);
  }

  /// Saved on its own at once: a photo needs no other prices.
  Future<void> _savePhoto(ImageSource? source) async {
    String? path;
    if (source != null) {
      path = (await ImagePicker().pickImage(source: source, maxWidth: 2200, maxHeight: 3000, imageQuality: 82))?.path;
      if (path == null || !mounted) return;
    }
    setState(() => _busy = true);
    try {
      await widget.api.saveRatesPhoto(_date, path);
      _ratesSaved.value++;
      final f = await widget.api.ratesForm('shop');
      if (mounted) {
        setState(() => _photo = f['photo'] as String?);
        _say(path == null ? (_ur ? 'تصویر ہٹا دی گئی۔' : 'Photo removed.') : (_ur ? 'تصویر محفوظ ہو گئی۔ یہ سب کو نظر آ رہی ہے۔' : 'Photo saved. Everyone can see it.'));
      }
    } catch (e) {
      if (mounted) _say(_problem(e, _ur));
    }
    if (mounted) setState(() => _busy = false);
  }

  Future<void> _leave() async {
    final go = await showDialog<bool>(
      context: context,
      builder: (c) => AlertDialog(
        title: Text(_ur ? 'محفوظ کیے بغیر واپس جائیں؟' : 'Leave without saving?'),
        content: Text(_ur ? 'آپ کی لکھی ہوئی قیمتیں محفوظ نہیں ہوئیں۔' : 'The prices you typed are not saved.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(c, true), child: Text(_ur ? 'واپس جائیں' : 'Leave')),
          FilledButton(style: disPrimaryButton(c), onPressed: () => Navigator.pop(c, false), child: Text(_ur ? 'یہیں رہیں' : 'Stay')),
        ],
      ),
    );
    if (go == true && mounted) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    final ur = _ur;
    final theme = Theme.of(context);
    final rows = _entries[_list];
    return PopScope(
      canPop: !_entries.values.any((l) => l.any((e) => e.changed)),
      onPopInvokedWithResult: (done, _) {
        if (!done) _leave();
      },
      child: Scaffold(
        appBar: AppBar(title: Text(ur ? 'آج کے نرخ درج کریں' : 'Enter today\'s rates', style: const TextStyle(fontWeight: FontWeight.w800))),
        body: rows == null
            ? Center(
                child: _error == null
                    ? const CircularProgressIndicator()
                    : Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [Text(_error!, textAlign: TextAlign.center), TextButton(onPressed: _open, child: Text(ur ? 'دوبارہ کوشش کریں' : 'Try again'))],
                      ),
              )
            : Column(
                children: [
                  Expanded(
                    // Not a lazy list: the page scrolls to the price that needs a look.
                    child: SingleChildScrollView(
                      key: ValueKey(_list),
                      padding: const EdgeInsets.fromLTRB(16, 8, 16, 20),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          _ListPicker(
                            list: _list,
                            isUr: ur,
                            onPick: (v) => setState(() {
                              _list = v;
                              _error = null;
                            }),
                          ),
                          const SizedBox(height: 12),
                          if (_list == 'shop') _photoPart(),
                          for (final g in _groups.entries)
                            if (rows.any((e) => e.item['group'] == g.key)) ...[
                              Padding(
                                padding: const EdgeInsets.fromLTRB(2, 16, 2, 8),
                                child: Text(ur ? g.value.$2 : g.value.$1, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                              ),
                              Card(
                                child: Column(
                                  children: [
                                    for (final (n, e) in rows.where((e) => e.item['group'] == g.key).indexed) ...[if (n > 0) const Divider(height: 1), _entry(e)],
                                  ],
                                ),
                              ),
                            ],
                        ],
                      ),
                    ),
                  ),
                  Material(
                    color: theme.colorScheme.surface,
                    child: SafeArea(
                      top: false,
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            if (_error != null)
                              Padding(
                                padding: const EdgeInsets.only(bottom: 8),
                                child: Semantics(liveRegion: true, child: Text(_error!, style: TextStyle(color: theme.colorScheme.error, fontWeight: FontWeight.w600))),
                              ),
                            FilledButton(style: disPrimaryButton(context), onPressed: _busy ? null : _save, child: Text(ur ? 'نرخ محفوظ کریں' : 'Save rates')),
                          ],
                        ),
                      ),
                    ),
                  ),
                ],
              ),
      ),
    );
  }

  Widget _photoPart() => FormPart(
        _ur ? 'سرکاری نرخ نامے کی تصویر' : 'Photo of the official list',
        help: _ur ? 'ضروری نہیں۔ یہ فوراً ثبوت کے طور پر سب کو نظر آتی ہے۔' : 'Optional. Everyone sees it at once, as proof.',
        children: [
          if (_photo != null)
            Row(
              children: [
                ClipRRect(borderRadius: BorderRadius.circular(10), child: postPicture(widget.api, _photo!, size: 84)),
                TextButton(onPressed: _busy ? null : () => _savePhoto(null), child: Text(_ur ? 'ہٹائیں' : 'Remove')),
              ],
            ),
          Row(
            children: [
              for (final (i, (source, icon, label)) in [
                (ImageSource.camera, Icons.camera_alt_outlined, _ur ? 'کیمرہ' : 'Camera'),
                (ImageSource.gallery, Icons.photo_library_outlined, _ur ? 'گیلری' : 'Gallery'),
              ].indexed) ...[
                if (i > 0) const SizedBox(width: 8),
                Expanded(child: OutlinedButton.icon(onPressed: _busy ? null : () => _savePhoto(source), icon: Icon(icon, size: 18), label: Text(label))),
              ],
            ],
          ),
        ],
      );

  Widget _entry(_Entry e) {
    final ur = _ur;
    final last = e.item['last'] as Map?;
    final lastText = last == null ? null : [last['min'], last['max']].where((v) => '$v'.isNotEmpty).toSet().join(' – ');
    final name = _name(e.item, ur);
    void typed() => setState(() => e.sure = false); // a new price needs a new "yes"
    Widget box(TextEditingController c, String hint) => Expanded(
          child: Semantics(
            label: '$name, $hint',
            child: TextField(
              controller: c,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              textDirection: TextDirection.ltr,
              maxLength: 12,
              decoration: InputDecoration(hintText: hint, counterText: '', isDense: true),
              onChanged: (_) => typed(),
            ),
          ),
        );
    return Padding(
      key: e.key,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(name, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
          Text(
            '${_per(e.item, ur)} · ${lastText == null ? (ur ? 'پہلے کوئی قیمت نہیں' : 'no price before') : '${ur ? 'پچھلی' : 'last'}: ${ltr(lastText)}'}',
            style: TextStyle(fontSize: 12.5, color: Theme.of(context).colorScheme.onSurfaceVariant),
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              box(e.min, ur ? 'کم' : 'Lowest'),
              const SizedBox(width: 8),
              box(e.max, ur ? 'زیادہ' : 'Highest'),
              if (last != null) ...[
                const SizedBox(width: 4),
                TextButton(
                  onPressed: () {
                    e.min.text = '${last['min']}';
                    e.max.text = '${last['max']}';
                    typed();
                  },
                  child: Text(ur ? 'پچھلی قیمت' : 'Same as last'),
                ),
              ],
            ],
          ),
          if (e.doubt case final d?)
            Padding(
              padding: const EdgeInsets.only(top: 10),
              child: _Warn(
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(ur ? 'یہ قیمت دیکھ لیں۔ پہلے ${ltr(d['was'])} روپے تھی، اب ${ltr(d['now'])} روپے۔' : 'Check this price. It was Rs ${ltr(d['was'])}, now Rs ${ltr(d['now'])}.'),
                    CheckboxListTile(
                      contentPadding: EdgeInsets.zero,
                      controlAffinity: ListTileControlAffinity.leading,
                      dense: true,
                      activeColor: disAccent(context),
                      title: Text(ur ? 'ہاں، یہ درست ہے' : 'Yes, it is right', style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w600)),
                      value: e.sure,
                      onChanged: (v) => setState(() => e.sure = v == true),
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
