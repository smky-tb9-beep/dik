import 'dart:async';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../config.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';
import '../theme/module_style.dart';
import '../widgets/module_frame.dart';
import '../widgets/business_card.dart';
import '../widgets/entry_form.dart';
import '../widgets/status_dot.dart';
import 'notices_screen.dart';

const bloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

/// The same limits as src/blood.php and src/donors.php on the server.
const bloodMaxDays = 7;
const donorRestDays = 84;

Map<String, String> donorTimes(bool ur) => {
      'any': ur ? 'کسی بھی وقت' : 'Any time',
      'day': ur ? 'دن (صبح 8 سے شام 6)' : 'Day (8am to 6pm)',
      'evening': ur ? 'شام (6 سے رات 11)' : 'Evening (6pm to 11pm)',
    };

String hospitalDecides(bool ur) => ur ? 'ہسپتال ہمیشہ خود ٹیسٹ کر کے فیصلہ کرتا ہے۔' : 'The hospital always tests and decides.';
String _bloodIsFree(bool ur) =>
    ur ? 'خون کا عطیہ مفت ہے۔ خون کے لیے نہ پیسے دیں، نہ مانگیں۔' : 'Giving blood is free. Never pay for blood and never ask for money.';
String _askLabel(bool ur) => ur ? 'خون کی درخواست دیں' : 'Ask for blood';
String _neededNow(bool ur) => ur ? 'ابھی خون چاہیے' : 'Blood needed now';

String _s(Map<String, dynamic> m, String key) => '${m[key] ?? ''}';

/// What went wrong, in words a person understands.
String _problem(Object e, bool ur) =>
    e is ApiException ? e.message : (ur ? 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کریں۔' : 'No internet connection. Please try again.');

List<Map<String, dynamic>> _rows(Object? items) => (items as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();

/// Its time has passed.
bool bloodEnded(Map<String, dynamic> r) => StatusDot.expired({'ends_at': r['needed_at']});

/// "2 bags needed at DHQ Hospital"; the marks keep a name in the other language in its place.
String bloodTitle(Map<String, dynamic> r, bool ur) {
  final at = '\u2068${r['hospital']}\u2069';
  if (r['bags'] == 1) return ur ? '$at میں 1 بوتل چاہیے' : '1 bag needed at $at';
  return ur ? '$at میں ${r['bags']} بوتلیں چاہییں' : '${r['bags']} bags needed at $at';
}

int _daysLeft(Map<String, dynamic> r) {
  final now = pakistanNow();
  return DateTime.parse('${_s(r, 'needed_at').substring(0, 10)}T00:00:00Z').difference(DateTime.utc(now.year, now.month, now.day)).inDays;
}

String bloodSoon(Map<String, dynamic> r, bool ur) => switch (_daysLeft(r)) {
      <= 0 => ur ? 'آج چاہیے' : 'Needed today',
      1 => ur ? 'کل چاہیے' : 'Needed tomorrow',
      final n => ur ? '$n دن میں چاہیے' : 'Needed in $n days',
    };

class BloodBadge extends StatelessWidget {
  final String group;
  const BloodBadge(this.group, {super.key});

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    return Container(
      width: 44,
      height: 44,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: dark ? DisColors.danger.withValues(alpha: 0.18) : DisColors.dangerSoft, borderRadius: BorderRadius.circular(12)),
      child: Text(
        ltr(group),
        style: TextStyle(color: dark ? const Color(0xFFFCA5A5) : DisColors.danger, fontWeight: FontWeight.w800, fontSize: 14),
      ),
    );
  }
}

class _Note extends StatelessWidget {
  final Widget child;
  const _Note(this.child);

  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: DisColors.amber.withValues(alpha: Theme.of(context).brightness == Brightness.dark ? 0.16 : 0.1),
          borderRadius: BorderRadius.circular(14),
        ),
        child: child,
      );
}

/// Opens a request's page; it will not pop up afterwards.
void openBlood(BuildContext context, Map<String, dynamic> r, DisApiClient api, bool ur) {
  savePopupSeen(['b${r['id']}']).ignore();
  Navigator.of(context).push(MaterialPageRoute(builder: (_) => BloodScreen(request: r, api: api, isUr: ur)));
}

/// Shows the most urgent request this donor can help with and this phone has not shown yet. True when it did.
/// The server lists only matching requests, and none for people who are not donors.
Future<bool> showBloodRequest(
  BuildContext context, {
  required DisApiClient api,
  required bool Function() isUr,
  required bool Function() free,
}) async {
  if (!api.isLoggedIn) return false;
  try {
    final all = _rows((await api.me())['blood_for_me']);
    final seen = await popupSeen();
    final fresh = all.where((r) => !seen.contains('b${r['id']}') && !bloodEnded(r)).toList();
    if (fresh.isEmpty || !free() || !context.mounted) return false;
    await savePopupSeen(fresh.map((r) => 'b${r['id']}'));
    if (!free() || !context.mounted) return false;
    final r = fresh.first;
    final ur = isUr();
    final go = await showDialog<String>(
      context: context,
      builder: (c) => PopupCard(
        isUr: ur,
        mark: bloodSoon(r, ur),
        badge: BloodBadge(_s(r, 'blood_group')),
        title: bloodTitle(r, ur),
        when: '${dayTime(_s(r, 'needed_at'), ur)} · ${_s(r, 'area')}',
        body: [Text('${ur ? 'آپ عموماً اس مریض کی مدد کر سکتے ہیں۔' : 'You can usually help this patient.'} ${hospitalDecides(ur)}')],
        seeAll: fresh.length > 1 ? (ur ? 'خون کی تمام درخواستیں دیکھیں (${fresh.length})' : 'See all blood requests (${fresh.length})') : null,
        see: ur ? 'درخواست دیکھیں' : 'See request',
      ),
    );
    if (!context.mounted) return true;
    if (go == 'one') openBlood(context, r, api, ur);
    if (go == 'all') Navigator.of(context).push(MaterialPageRoute(builder: (_) => BloodListScreen(api: api, isUr: ur)));
    return true;
  } catch (_) {
    return false; // no internet, or nothing can be remembered: better no popup than one every time
  }
}

/// One request in a list; opens its page.
class BloodCard extends StatelessWidget {
  final Map<String, dynamic> request;
  final DisApiClient api;
  final bool isUr;
  const BloodCard({super.key, required this.request, required this.api, required this.isUr});

  @override
  Widget build(BuildContext context) {
    final ur = isUr;
    final r = request;
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => openBlood(context, r, api, ur),
        child: Padding(
          padding: const EdgeInsets.all(15),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              BloodBadge(_s(r, 'blood_group')),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(bloodTitle(r, ur), style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                    const SizedBox(height: 4),
                    if (_daysLeft(r) < 2) ImportantMark(bloodSoon(r, ur)) else Text(bloodSoon(r, ur)),
                    const SizedBox(height: 6),
                    Wrap(spacing: 14, runSpacing: 2, children: [Text(dayTime(_s(r, 'needed_at'), ur)), Text(_s(r, 'area'))]),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Everything about one request. It asks the server again: in the meantime the blood may have been found.
class BloodScreen extends StatefulWidget {
  final Map<String, dynamic> request;
  final DisApiClient api;
  final bool isUr;
  const BloodScreen({super.key, required this.request, required this.api, required this.isUr});

  @override
  State<BloodScreen> createState() => _BloodScreenState();
}

class _BloodScreenState extends State<BloodScreen> {
  late Map<String, dynamic> _r = widget.request;
  bool _gone = false;

  @override
  void initState() {
    super.initState();
    _refresh();
  }

  Future<void> _refresh() async {
    try {
      final r = await widget.api.bloodRequest(_r['id'] as int);
      if (mounted) setState(() => _r = r);
    } catch (e) {
      if (mounted && e is ApiException && e.statusCode == 404) setState(() => _gone = true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final r = _r;
    final theme = Theme.of(context);
    final title = Text(ur ? 'خون کی درخواست' : 'Blood request', style: const TextStyle(fontWeight: FontWeight.w800));
    if (_gone || bloodEnded(r)) {
      return Scaffold(appBar: AppBar(title: title), body: Center(child: Text(ur ? 'یہ درخواست ختم ہو چکی ہے' : 'This request has ended')));
    }
    final group = ltr(r['blood_group']);
    final heading = r['bags'] == 1
        ? (ur ? '$group کی 1 بوتل چاہیے' : '1 bag of $group needed')
        : (ur ? '$group کی ${r['bags']} بوتلیں چاہییں' : '${r['bags']} bags of $group needed');
    final when = dayTime(_s(r, 'needed_at'), ur);
    final link = AppConfig.sitePage('blood.php', ur: ur).replace(queryParameters: {'id': '${r['id']}'});
    Widget wide(Widget button) => SizedBox(width: double.infinity, child: button);
    return Scaffold(
      appBar: AppBar(
        title: title,
        actions: [
          IconButton(
            tooltip: ur ? 'واٹس ایپ پر شیئر کریں' : 'Share on WhatsApp',
            icon: const Icon(Icons.share_outlined),
            onPressed: () => launchUrl(
              Uri.https('wa.me', '/', {'text': '$heading\n${r['hospital']}, ${r['area']}\n$when\n$link'}),
              mode: LaunchMode.externalApplication,
            ),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
        children: [
          Text(heading, style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
          const SizedBox(height: 6),
          Align(alignment: AlignmentDirectional.centerStart, child: ImportantMark(bloodSoon(r, ur))),
          const SizedBox(height: 12),
          FormPart(
            ur ? 'رابطہ' : 'Contact',
            children: [
              Text(_s(r, 'contact_name'), style: const TextStyle(fontWeight: FontWeight.w700)),
              wide(FilledButton.icon(
                style: disPrimaryButton(context),
                onPressed: () => DisLauncher.call(_s(r, 'phone')),
                icon: const Icon(Icons.call_rounded, size: 18),
                label: Text('${ur ? 'کال کریں' : 'Call'} ${ltr(r['phone'])}'),
              )),
              if (_s(r, 'whatsapp').isNotEmpty)
                wide(OutlinedButton.icon(
                  onPressed: () => DisLauncher.whatsapp(_s(r, 'whatsapp')),
                  icon: const Icon(Icons.chat_outlined, size: 18),
                  label: Text(ur ? 'واٹس ایپ' : 'WhatsApp'),
                )),
            ],
          ),
          const SizedBox(height: 12),
          _Note(Text(_bloodIsFree(ur), style: const TextStyle(height: 1.45))),
          const SizedBox(height: 12),
          FormPart(
            ur ? 'کہاں اور کب' : 'Where and when',
            children: [
              Text('${r['hospital']}\n${r['area']}', style: const TextStyle(fontWeight: FontWeight.w700, height: 1.45)),
              Text('${ur ? 'کب تک چاہیے' : 'Needed by'}: $when'),
            ],
          ),
          if (_s(r, 'note').isNotEmpty) ...[
            const SizedBox(height: 12),
            FormPart(ur ? 'نوٹ' : 'Note', children: [Text('\u2068${r['note']}\u2069', style: const TextStyle(height: 1.5))]),
          ],
          const SizedBox(height: 12),
          FormPart(
            ur ? 'عموماً کون دے سکتا ہے' : 'Who can usually give',
            children: [
              Wrap(spacing: 8, runSpacing: 8, children: [for (final g in r['givers'] as List? ?? []) BloodBadge('$g')]),
              Text(hospitalDecides(ur), style: theme.textTheme.bodySmall),
            ],
          ),
        ],
      ),
    );
  }
}

/// All open requests, soonest needed first.
class BloodListScreen extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final VoidCallback? onAsk;
  const BloodListScreen({super.key, required this.api, required this.isUr, this.onAsk});

  @override
  State<BloodListScreen> createState() => _BloodListScreenState();
}

class _BloodListScreenState extends State<BloodListScreen> {
  List<Map<String, dynamic>>? _items;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final items = _rows((await widget.api.blood())['items']);
      if (mounted) {
        setState(() {
          _items = items;
          _error = null;
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() {
          _items = const [];
          _error = _problem(e, widget.isUr);
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final items = _items;
    return Scaffold(
      appBar: AppBar(title: Text(_neededNow(ur), style: const TextStyle(fontWeight: FontWeight.w800))),
      body: items == null
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _load,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
                children: [
                  Text(_bloodIsFree(ur), style: Theme.of(context).textTheme.bodySmall?.copyWith(height: 1.45)),
                  const SizedBox(height: 12),
                  if (widget.onAsk != null) ...[
                    FilledButton(style: disPrimaryButton(context), onPressed: widget.onAsk, child: Text(_askLabel(ur))),
                    const SizedBox(height: 12),
                  ],
                  if (items.isEmpty)
                    Padding(
                      padding: const EdgeInsets.all(36),
                      child: Text(_error ?? (ur ? 'اس وقت کسی کو خون کی ضرورت نہیں۔' : 'Nobody is asking for blood right now.'), textAlign: TextAlign.center),
                    ),
                  for (final r in items) Padding(padding: const EdgeInsets.only(bottom: 10), child: BloodCard(request: r, api: widget.api, isUr: ur)),
                ],
              ),
            ),
    );
  }
}

/// Matching donors as a page of their own, for a family that has just asked for blood.
void openDonors(BuildContext context, DisApiClient api, bool ur, String group) => Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(title: Text(ur ? 'خون عطیہ کرنے والے' : 'Blood donors', style: const TextStyle(fontWeight: FontWeight.w800))),
        body: DonorsTab(api: api, isUr: ur, firstGroup: group),
      ),
    ));

/// Donors for a patient's group. Nothing here is kept on the phone: without internet no number could be opened.
class DonorsTab extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final String firstGroup;
  final VoidCallback? onOpenAccount;

  /// Opens the 'blood' or 'donor' form; without it the buttons are left out.
  final void Function(String form)? onPost;
  const DonorsTab({super.key, required this.api, required this.isUr, this.firstGroup = '', this.onOpenAccount, this.onPost});

  @override
  State<DonorsTab> createState() => _DonorsTabState();
}

class _DonorsTabState extends State<DonorsTab> {
  late String _group = widget.firstGroup;
  late String _sub = ModuleScope.read(context)?.sub ?? '';
  String? _login;
  final _area = TextEditingController();
  Timer? _typing;
  bool _loading = true;
  bool _mine = false;
  String? _error;
  List<Map<String, dynamic>> _items = [];
  List<Map<String, dynamic>> _asks = [];
  int _total = 0;
  int _request = 0;
  int? _opening;
  bool _asksFailed = false;

  @override
  void initState() {
    super.initState();
    _login = widget.api.bearerToken;
    _loadAll();
  }

  /// Another person, or nobody, is logged in now: opened numbers must go.
  @override
  void didUpdateWidget(covariant DonorsTab old) {
    super.didUpdateWidget(old);
    if (widget.api.bearerToken == _login) return;
    _login = widget.api.bearerToken;
    _items = [];
    _loadAll();
  }

  @override
  void dispose() {
    _typing?.cancel();
    _area.dispose();
    super.dispose();
  }

  Future<void> _loadAll() => Future.wait([_load(), if (widget.onPost != null) _loadAsks()]);

  Future<void> _loadAsks() async {
    List<Map<String, dynamic>> asks;
    var failed = false;
    try {
      asks = _rows((await widget.api.blood())['items']);
    } catch (_) {
      asks = [];
      failed = true;
    }
    if (!mounted) return;
    setState(() {
      _asks = asks;
      _asksFailed = failed;
    });
  }

  /// [more] adds the next page; otherwise the list starts again.
  Future<void> _load({bool more = false}) async {
    final mine = ++_request; // a slow older answer must not replace a newer one
    setState(() {
      _error = null;
      if (!more) _loading = true;
    });
    try {
      final res = await widget.api.donors(group: _group, area: _area.text.trim(), page: more ? _items.length ~/ 20 + 1 : 1);
      if (!mounted || mine != _request) return;
      final got = _rows(res['items']);
      final seen = {if (more) for (final d in _items) d['id']};
      setState(() {
        _loading = false;
        _mine = res['mine'] == true;
        _items = [if (more) ..._items, ...got.where((d) => !seen.contains(d['id']))];
        _total = more && got.isEmpty ? _items.length : res['total'] as int? ?? _items.length;
      });
    } catch (e) {
      if (!mounted || mine != _request) return;
      setState(() {
        _loading = false;
        _error = _problem(e, widget.isUr);
        if (!more) _items = [];
      });
    }
  }

  void _say(String s) => ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(s)));

  Future<void> _open(Map<String, dynamic> d) async {
    final login = widget.api.bearerToken;
    setState(() => _opening = d['id'] as int);
    try {
      final number = await widget.api.openDonor(d['id'] as int);
      if (mounted && login == widget.api.bearerToken) setState(() => d.addAll(number));
    } catch (e) {
      if (!mounted) return;
      if (e is ApiException && e.statusCode == 401 && widget.onOpenAccount != null) {
        widget.onOpenAccount!(); // the login has run out
      } else {
        _say(_problem(e, widget.isUr));
      }
    } finally {
      if (mounted) setState(() => _opening = null);
    }
  }

  Future<void> _report(Map<String, dynamic> d) async {
    final ur = widget.isUr;
    ScaffoldMessenger.of(context).clearSnackBars(); // it would cover the form's send button
    final sent = await Navigator.of(context).push<bool>(MaterialPageRoute(
      builder: (_) => reportForm(ur: ur, caller: false, send: (v) => widget.api.donorAction('report', {...v, 'id': d['id']})),
    ));
    if (sent == true && mounted) _say(ur ? 'شکریہ۔ ہماری ٹیم دیکھے گی۔' : 'Thank you. Our team will look at it.');
  }

  Widget _pill(String label, String group) {
    final theme = Theme.of(context);
    final active = _group == group;
    return Semantics(
      button: true,
      selected: active,
      child: Material(
        color: active ? DisColors.danger : theme.cardTheme.color ?? theme.colorScheme.surface,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(11),
          side: active ? BorderSide.none : BorderSide(color: theme.colorScheme.outlineVariant),
        ),
        child: InkWell(
          borderRadius: BorderRadius.circular(11),
          onTap: () {
            _group = group;
            _load();
          },
          child: Container(
            height: 42,
            alignment: Alignment.center,
            child: Text(label, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13.5, color: active ? Colors.white : theme.colorScheme.onSurface)),
          ),
        ),
      ),
    );
  }

  Widget _card(Map<String, dynamic> d) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, fontSize: 13);
    final phone = _s(d, 'phone');
    final gave = _s(d, 'last_gave');
    final same = d['blood_group'] == _group;
    final loggedIn = widget.api.isLoggedIn;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            BloodBadge(_s(d, 'blood_group')),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(_s(d, 'name'), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15.5)),
                  const SizedBox(height: 2),
                  Text(
                    '${_s(d, 'area')} · ${gave.isEmpty ? (ur ? 'پہلے کبھی نہیں دیا' : 'Has not given before') : '${ur ? 'آخری عطیہ:' : 'Last gave in'} ${monthName(gave, ur)}'}',
                    style: muted,
                  ),
                  if (_group.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(
                        same ? (ur ? 'وہی گروپ' : 'Same group') : (ur ? 'عموماً ${ltr(_group)} کو دے سکتے ہیں' : 'Can usually give to ${ltr(_group)}'),
                        style: same ? TextStyle(color: disAccent(context), fontWeight: FontWeight.w700, fontSize: 13) : muted,
                      ),
                    ),
                  const SizedBox(height: 8),
                  if (phone.isEmpty)
                    OutlinedButton.icon(
                      onPressed: !loggedIn ? widget.onOpenAccount : (_opening == null ? () => _open(d) : null),
                      icon: const Icon(Icons.call_outlined, size: 17),
                      label: Text(loggedIn ? (ur ? 'نمبر دکھائیں' : 'Show number') : (ur ? 'نمبر دیکھنے کے لیے لاگ ان کریں' : 'Log in to see the number')),
                    )
                  else ...[
                    Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      children: [
                        FilledButton.icon(
                          style: disPrimaryButton(context),
                          onPressed: () => DisLauncher.call(phone),
                          icon: const Icon(Icons.call_rounded, size: 17),
                          label: Text(ltr(phone)),
                        ),
                        if (_s(d, 'whatsapp').isNotEmpty)
                          OutlinedButton.icon(
                            onPressed: () => DisLauncher.whatsapp(_s(d, 'whatsapp')),
                            icon: const Icon(Icons.chat_outlined, size: 17),
                            label: Text(ur ? 'واٹس ایپ' : 'WhatsApp'),
                          ),
                      ],
                    ),
                    if ({'day', 'evening'}.contains(d['best_time']))
                      Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Text('${ur ? 'کال کا بہترین وقت:' : 'Best time to call:'} ${donorTimes(ur)[d['best_time']]}', style: muted),
                      ),
                    TextButton(
                      style: TextButton.styleFrom(padding: EdgeInsets.zero, foregroundColor: theme.colorScheme.onSurfaceVariant),
                      onPressed: () => _report(d),
                      child: Text(ur ? 'مسئلہ بتائیں' : 'Report a problem'),
                    ),
                  ],
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.45);
    final post = widget.onPost;
    final g = ltr(_group);
    final asks = _asks.where((r) => !bloodEnded(r)).toList();
    Widget heading(String s) => Text(s, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800));
    final found = _group.isEmpty
        ? (ur ? '$_total عطیہ دہندگان دستیاب۔' : '$_total donors available.')
        : _total == 1
            ? (ur ? '1 عطیہ دہندہ عموماً $g کے مریض کی مدد کر سکتا ہے۔' : '1 donor can usually give to $g.')
            : (ur ? '$_total عطیہ دہندگان عموماً $g کے مریض کی مدد کر سکتے ہیں۔' : '$_total donors can usually give to $g.');
    final module = ModuleScope.of(context) != null;
    final list = RefreshIndicator(
      onRefresh: _loadAll,
      child: ListView(
        padding: module ? const EdgeInsets.fromLTRB(16, 12, 16, moduleListEnd) : const EdgeInsets.fromLTRB(16, 2, 16, 24),
        children: [
          if (module && _sub == '') ...[
            FilledButton(style: disPrimaryButton(context), onPressed: () => post!('blood'), child: Text(_askLabel(ur), textAlign: TextAlign.center)),
            const SizedBox(height: 14),
            for (final r in asks) Padding(padding: const EdgeInsets.only(bottom: 10), child: BloodCard(request: r, api: widget.api, isUr: ur)),
            if (asks.isEmpty)
              Padding(
                padding: const EdgeInsets.all(30),
                child: Text(
                  _asksFailed ? (ur ? 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کریں۔' : 'No internet connection. Please try again.') : (ur ? 'اس وقت کسی کو خون کی ضرورت نہیں۔' : 'Nobody is asking for blood right now.'),
                  textAlign: TextAlign.center,
                ),
              ),
          ],
          if (module && _sub != '') ...[
            Text(ur ? 'ڈی آئی خان کے رضاکار۔ براہ کرم صرف حقیقی ضرورت پر کال کریں۔' : 'Volunteers in D.I. Khan. Please call only for a real need.', style: small),
            const SizedBox(height: 10),
            OutlinedButton(
              onPressed: () => post!('donor'),
              child: Text(_mine ? (ur ? 'آپ کی تفصیلات' : 'Your donor details') : (ur ? 'عطیہ دہندہ بنیں' : 'Become a donor'), textAlign: TextAlign.center),
            ),
            const SizedBox(height: 14),
          ],
          if (post != null && !module) ...[
            Text(ur ? 'ڈی آئی خان کے رضاکار۔ براہ کرم صرف حقیقی ضرورت پر کال کریں۔' : 'Volunteers in D.I. Khan. Please call only for a real need.', style: small),
            const SizedBox(height: 10),
            Row(
              children: [
                Expanded(child: FilledButton(
                    style: disPrimaryButton(context).copyWith(padding: const WidgetStatePropertyAll(EdgeInsets.symmetric(horizontal: 10))),
                    onPressed: () => post('blood'),
                    child: Text(_askLabel(ur), textAlign: TextAlign.center),
                  )),
                const SizedBox(width: 10),
                Expanded(
                  child: OutlinedButton(
                    style: OutlinedButton.styleFrom(minimumSize: const Size(0, 46), padding: const EdgeInsets.symmetric(horizontal: 10)),
                    onPressed: () => post('donor'),
                    child: Text(_mine ? (ur ? 'آپ کی تفصیلات' : 'Your donor details') : (ur ? 'عطیہ دہندہ بنیں' : 'Become a donor'), textAlign: TextAlign.center),
                  ),
                ),
              ],
            ),
            if (asks.isNotEmpty) ...[
              const SizedBox(height: 18),
              Row(
                children: [
                  Expanded(child: heading(_neededNow(ur))),
                  TextButton(
                    style: TextButton.styleFrom(foregroundColor: disAccent(context)),
                    onPressed: () => Navigator.of(context).push(MaterialPageRoute(
                      builder: (c) => BloodListScreen(
                        api: widget.api,
                        isUr: ur,
                        onAsk: () {
                          Navigator.pop(c);
                          post('blood');
                        },
                      ),
                    )),
                    child: Text(ur ? 'سب دیکھیں (${asks.length})' : 'See all (${asks.length})'),
                  ),
                ],
              ),
              for (final r in asks.take(2)) Padding(padding: const EdgeInsets.only(bottom: 10), child: BloodCard(request: r, api: widget.api, isUr: ur)),
            ],
            const SizedBox(height: 14),
          ],
          if (!module || _sub != '') ...[heading(ur ? 'مریض کا مطلوبہ بلڈ گروپ' : 'Blood group the patient needs'),
          const SizedBox(height: 10),
          for (final row in [bloodGroups.sublist(0, 4), bloodGroups.sublist(4)])
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Row(
                children: [
                  for (final (i, x) in row.indexed) ...[if (i > 0) const SizedBox(width: 8), Expanded(child: _pill(ltr(x), x))],
                ],
              ),
            ),
          const SizedBox(height: 2),
          TextField(
            controller: _area,
            maxLength: 100,
            decoration: InputDecoration(hintText: ur ? 'علاقہ (اختیاری)' : 'Area (optional)', prefixIcon: const Icon(Icons.place_outlined), counterText: ''),
            onChanged: (_) {
              _typing?.cancel();
              _typing = Timer(const Duration(milliseconds: 450), _load);
            },
          ),
          const SizedBox(height: 12),
          if (_loading)
            const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator()))
          else if (_items.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 30, horizontal: 16),
              child: Text(
                _error ??
                    '${_group.isEmpty ? (ur ? 'اس وقت کوئی عطیہ دہندہ دستیاب نہیں۔' : 'No donors are available right now.') : (ur ? 'اس وقت $g کے لیے کوئی عطیہ دہندہ دستیاب نہیں۔' : 'No donors for $g are available right now.')}\n'
                        '${ur ? 'ہسپتال کے بلڈ بینک سے بھی پوچھیں۔' : 'Ask the hospital blood bank too.'}',
                textAlign: TextAlign.center,
                style: const TextStyle(height: 1.6),
              ),
            )
          else ...[
            Semantics(liveRegion: true, child: Text('$found ${hospitalDecides(ur)}', style: small)),
            const SizedBox(height: 10),
            for (final d in _items) Padding(padding: const EdgeInsets.only(bottom: 10), child: _card(d)),
            if (_error != null) Padding(padding: const EdgeInsets.only(bottom: 10), child: Text(_error!, textAlign: TextAlign.center)),
            if (_items.length < _total) OutlinedButton(onPressed: () => _load(more: true), child: Text(ur ? 'مزید دکھائیں' : 'Show more')),
          ],
          ],
        ],
      ),
    );
    if (!module) return list;
    return ModuleFrame(
      isUr: ur,
      submenu: [('', ur ? 'درخواستیں' : 'Requests', asks.isEmpty ? null : asks.length), ('donors', ur ? 'عطیہ دہندگان' : 'Find donors', null)],
      selected: _sub,
      onSelect: (v) => setState(() => _sub = v),
      onAdd: () => post!(_sub == '' ? 'blood' : 'donor'),
      addLabel: _sub == '' ? _askLabel(ur) : (ur ? 'عطیہ دہندہ بنیں' : 'Become a donor'),
      child: list,
    );
  }
}

/// "Report a problem" about a donor, or "Report a caller" with the caller's number.
EntryForm reportForm({required bool ur, required bool caller, required Future<void> Function(Map<String, String> v) send}) {
  final money = ur ? 'پیسے مانگے' : 'Asked for money';
  final other = ur ? 'کوئی اور بات' : 'Something else';
  return EntryForm(
    title: caller ? (ur ? 'کال کرنے والے کی شکایت' : 'Report a caller') : (ur ? 'مسئلہ بتائیں' : 'Report a problem'),
    sendLabel: ur ? 'شکایت بھیجیں' : 'Send report',
    isUr: ur,
    parts: (f) => [
      FormPart(
        ur ? 'کیا ہوا؟' : 'What happened?',
        help: ur ? 'صرف ہماری ٹیم اسے دیکھے گی۔' : 'Only our team sees this.',
        children: [
          if (caller) f.text('phone', ur ? 'کال کرنے والے کا نمبر' : 'The caller\'s number', max: 20, hint: '0300-1234567', keyboard: TextInputType.phone),
          f.pick('reason', ur ? 'منتخب کریں…' : 'Choose…', caller
              ? {
                  'money': money,
                  'rude': ur ? 'بدتمیزی کی' : 'Was rude',
                  'no_need': ur ? 'اصل میں ضرورت نہیں تھی' : 'There was no real need',
                  'other': other,
                }
              : {
                  'number': ur ? 'نمبر کام نہیں کرتا' : 'The number does not work',
                  'not_donor': ur ? 'یہ شخص عطیہ دہندہ نہیں' : 'This person is not a donor',
                  'money': money,
                  'other': other,
                }),
          f.text('note', ur ? 'نوٹ (اختیاری)' : 'Note (optional)', min: 0, max: 300, lines: 2),
        ],
      ),
    ],
    send: send,
  );
}

/// The "Ask for blood" form. [old] with an id is corrected; with status 'copy' it is the closed request a new one starts from.
EntryForm bloodForm({required DisApiClient api, required bool ur, required Map<String, dynamic>? old, String? reason, required void Function(String group) onSent}) {
  final edit = old != null && old['status'] != 'copy';
  final optional = ur ? ' (اختیاری)' : ' (optional)';
  const keys = ['blood_group', 'bags', 'hospital', 'area', 'needed_at', 'contact_name', 'phone', 'whatsapp', 'note'];
  return EntryForm(
    title: edit ? (ur ? 'خون کی درخواست میں ترمیم' : 'Edit blood request') : _askLabel(ur),
    sendLabel: ur ? 'جائزے کے لیے بھیجیں' : 'Send for review',
    isUr: ur,
    reason: reason,
    initial: {
      for (final k in keys) k: _s(old ?? const {}, k),
      if (old == null) 'bags': '1',
      'needed_at': old == null || bloodEnded(old) ? '' : _s(old, 'needed_at').substring(0, 16), // a time that has passed is asked again
    },
    parts: (f) {
      final now = pakistanNow();
      return [
        _Note(Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              ur ? 'ہماری منظوری کا انتظار نہ کریں۔ عطیہ دہندگان کو ابھی کال کریں اور ہسپتال کے بلڈ بینک سے بھی پوچھیں۔' : 'Do not wait for our review. Call donors now and ask the hospital blood bank too.',
              style: const TextStyle(height: 1.45),
            ),
            TextButton(
              style: TextButton.styleFrom(padding: EdgeInsets.zero, foregroundColor: disAccent(f.context)),
              onPressed: () => openDonors(f.context, api, ur, f.value('blood_group')),
              child: Text(ur ? 'موزوں عطیہ دہندگان دیکھیں' : 'See matching donors', style: const TextStyle(fontWeight: FontWeight.w700)),
            ),
          ],
        )),
        FormPart(
          ur ? 'کیا چاہیے' : 'What is needed',
          help: ur ? 'ہسپتال کی پرچی والا گروپ لکھیں۔' : 'Write the group on the hospital slip.',
          children: [
            f.pick('blood_group', ur ? 'بلڈ گروپ' : 'Blood group', {for (final g in bloodGroups) g: ltr(g)}),
            f.pick('bags', ur ? 'بوتلیں' : 'Bags', {for (var i = 1; i <= 10; i++) '$i': '$i'}),
            f.dateTime('needed_at', ur ? 'کب تک چاہیے' : 'Needed by',
                first: DateTime(now.year, now.month, now.day), last: DateTime(now.year, now.month, now.day + bloodMaxDays)),
          ],
        ),
        FormPart(
          ur ? 'ہسپتال' : 'Hospital',
          help: ur ? 'عطیہ دہندہ یہاں آئیں گے۔' : 'Donors come here.',
          children: [
            f.text('hospital', ur ? 'ہسپتال کا نام' : 'Hospital name', min: 2, max: 150),
            f.text('area', ur ? 'علاقہ' : 'Area', min: 2, max: 100),
          ],
        ),
        FormPart(
          ur ? 'رابطہ' : 'Contact',
          help: ur ? 'یہ سب کو نظر آتا ہے۔ مریض کا نام یا بیماری نہ لکھیں۔' : 'Everyone sees this. Do not write the name or illness of the patient.',
          children: [
            f.text('contact_name', ur ? 'رابطے کا نام' : 'Contact name', min: 2, max: 100),
            f.phone('phone'),
            f.text('whatsapp', (ur ? 'واٹس ایپ' : 'WhatsApp') + optional, min: 0, max: 20, hint: '0300-1234567', keyboard: TextInputType.phone),
            f.text('note', (ur ? 'نوٹ' : 'Note') + optional, min: 0, max: 300, lines: 2, hint: ur ? 'کس گیٹ یا وارڈ پر آنا ہے' : 'Which gate or ward to come to'),
          ],
        ),
      ];
    },
    send: (v) async {
      await api.bloodAction(edit ? 'resend' : 'create', {if (edit) 'id': old['id'], for (final k in keys) k: v[k] ?? ''});
      onSent(v['blood_group']!);
    },
  );
}
