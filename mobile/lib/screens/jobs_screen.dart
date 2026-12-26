import 'dart:async';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../config.dart';
import '../services/api_client.dart';
import '../services/offline_cache.dart';
import '../theme/dis_theme.dart';
import '../widgets/business_card.dart';
import '../widgets/entry_form.dart';

// The same choices as job_types(), job_times() … on the server (src/jobs.php).
Map<String, String> jobKinds(bool ur) => {
      'shop': ur ? 'میری دکان' : 'My shop',
      'private': ur ? 'کوئی اور کاروبار یا گھرانہ' : 'Another business or family',
      'government': ur ? 'سرکاری دفتر' : 'Government office',
    };

Map<String, String> jobTypes(bool ur) => {
      'sales': ur ? 'دکان اور فروخت' : 'Shop and sales',
      'driver': ur ? 'ڈرائیور' : 'Driver',
      'teacher': ur ? 'استاد' : 'Teacher',
      'medical': ur ? 'طبی عملہ' : 'Medical',
      'office': ur ? 'دفتر اور کمپیوٹر' : 'Office and computer',
      'security': ur ? 'سیکیورٹی گارڈ' : 'Security guard',
      'cook': ur ? 'باورچی اور ہوٹل' : 'Cook and hotel',
      'skilled': ur ? 'ہنر مند کاریگر' : 'Skilled trade',
      'labour': ur ? 'مزدوری' : 'Labour',
      'home': ur ? 'گھریلو کام' : 'Home help',
      'other': ur ? 'دیگر' : 'Other',
    };

Map<String, String> jobTimes(bool ur) => {
      'full': ur ? 'کل وقتی' : 'Full-time',
      'part': ur ? 'جز وقتی' : 'Part-time',
      'daily': ur ? 'یومیہ اجرت' : 'Daily wage',
      'intern': ur ? 'انٹرن شپ' : 'Internship',
    };

Map<String, String> jobOpenTo(bool ur) => {
      'any': ur ? 'سب' : 'Anyone',
      'men': ur ? 'مرد' : 'Men',
      'women': ur ? 'خواتین' : 'Women',
    };

Map<String, String> jobEducation(bool ur) => {
      'any': ur ? 'تعلیم کی شرط نہیں' : 'Any education',
      'middle': ur ? 'مڈل' : 'Middle',
      'matric': ur ? 'میٹرک' : 'Matric',
      'inter': ur ? 'انٹر' : 'Inter',
      'diploma': ur ? 'ڈپلومہ' : 'Diploma',
      'bachelor': ur ? 'بیچلر' : 'Bachelor',
      'master': ur ? 'ماسٹر' : 'Master',
    };

/// The text of a field, or '' when it is empty.
String _s(Map<String, dynamic> m, String key) => '${m[key] ?? ''}';

/// Posts of an advertisement; a job saved on the phone by an older app has only its title.
List<Map<String, dynamic>> jobPosts(Map<String, dynamic> j) {
  final posts = (j['posts'] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
  return posts.isEmpty ? [{'name': j['title'], 'type': 'other', 'seats': 1, 'education': 'any'}] : posts;
}

List<String> jobPhotos(Map<String, dynamic> j) => (j['photos'] as List? ?? []).map((e) => '$e').toList();

/// Ways to apply. Older jobs have one free text, which may be just a phone number.
Map<String, String> jobApply(Map<String, dynamic> j) {
  final ways = {
    for (final k in ['phone', 'whatsapp', 'address', 'website'])
      if (_s(j, k).isNotEmpty) k: _s(j, k),
  };
  if (ways.isNotEmpty) return ways;
  final c = _s(j, 'contact');
  return {RegExp(r'^[\d\s+()\-]{7,}$').hasMatch(c) ? 'phone' : 'address': c};
}

DateTime _today() {
  final n = DateTime.now();
  return DateTime.utc(n.year, n.month, n.day);
}

/// "3 days left" in the last week, else the date, and whether it is soon.
(String, bool) jobLeft(Map<String, dynamic> j, bool ur) {
  final until = DateTime.tryParse('${_s(j, 'expires_at')}T00:00:00Z');
  final n = until?.difference(_today()).inDays;
  if (n == null || n > 7) return (ur ? '${ltr(j['expires_at'])} تک' : 'Until ${_s(j, 'expires_at')}', false);
  if (n < 1) return (ur ? 'آج آخری دن ہے' : 'Last day today', true);
  return (ur ? '$n دن باقی' : (n == 1 ? '1 day left' : '$n days left'), true);
}

bool _isGov(Map<String, dynamic> j) => j['kind'] == 'government';

Widget _badge(BuildContext context, Map<String, dynamic> j, bool ur) {
  final dark = Theme.of(context).brightness == Brightness.dark;
  if (_isGov(j)) {
    final c = dark ? const Color(0xFF93B4FF) : const Color(0xFF1D4ED8);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 1),
      decoration: BoxDecoration(color: c.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(6)),
      child: Text(ur ? 'سرکاری' : 'Government', style: TextStyle(color: c, fontWeight: FontWeight.w700, fontSize: 12.5)),
    );
  }
  if (j['shop_id'] == null) return const SizedBox.shrink();
  return Row(
    mainAxisSize: MainAxisSize.min,
    children: [
      Icon(Icons.check_rounded, size: 16, color: disAccent(context)),
      const SizedBox(width: 3),
      Text(ur ? 'منظور شدہ دکان' : 'Approved shop', style: TextStyle(color: disAccent(context), fontWeight: FontWeight.w700, fontSize: 13)),
    ],
  );
}

/// One advertisement in a list; opens its page.
class JobCard extends StatelessWidget {
  final Map<String, dynamic> job;
  final DisApiClient api;
  final bool isUr;
  const JobCard({super.key, required this.job, required this.api, required this.isUr});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final ur = isUr;
    final posts = jobPosts(job);
    final seats = posts.fold<int>(0, (n, p) => n + (int.tryParse('${p['seats']}') ?? 1));
    final (left, soon) = jobLeft(job, ur);
    final color = _isGov(job) ? disAccent(context) : DisColors.blue;
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, fontSize: 13);
    final pay = posts.length == 1 ? _s(posts.first, 'pay') : '';
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => JobScreen(job: job, api: api, isUr: ur))),
        child: Padding(
          padding: const EdgeInsets.all(15),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(color: color.withValues(alpha: 0.13), borderRadius: BorderRadius.circular(12)),
                child: Icon(_isGov(job) ? Icons.account_balance_outlined : Icons.work_outline_rounded, size: 22, color: color),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(_s(job, 'title'), style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                    const SizedBox(height: 3),
                    Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        Text(_s(job, 'employer'), style: muted),
                        _badge(context, job, ur),
                        if (job['sponsored'] == true) SponsoredTag(isUr: ur),
                      ],
                    ),
                    const SizedBox(height: 6),
                    Wrap(
                      spacing: 14,
                      runSpacing: 2,
                      children: [
                        if (posts.length > 1)
                          Text(ur ? '${posts.length} آسامیاں' : '${posts.length} posts', style: const TextStyle(fontWeight: FontWeight.w700))
                        else if (pay.isNotEmpty)
                          Text(pay, style: const TextStyle(fontWeight: FontWeight.w700)),
                        if (seats > 1) Text(ur ? '$seats درکار' : '$seats needed'),
                        if (jobTimes(ur)[job['job_time']] != null) Text(jobTimes(ur)[job['job_time']]!),
                        Text(_s(job, 'area')),
                        Text(left, style: soon ? const TextStyle(color: DisColors.amber, fontWeight: FontWeight.w700) : null),
                      ],
                    ),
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

/// Everything about one advertisement.
class JobScreen extends StatelessWidget {
  final Map<String, dynamic> job;
  final DisApiClient api;
  final bool isUr;
  const JobScreen({super.key, required this.job, required this.api, required this.isUr});

  Future<void> _open(Uri uri) => launchUrl(uri, mode: LaunchMode.externalApplication);

  @override
  Widget build(BuildContext context) {
    final ur = isUr;
    final theme = Theme.of(context);
    final dark = theme.brightness == Brightness.dark;
    final muted = theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant);
    final apply = jobApply(job);
    final (left, soon) = jobLeft(job, ur);
    final link = Uri.tryParse(apply['website'] ?? '');
    final photos = jobPhotos(job);
    final open = jobOpenTo(ur)[job['open_to']];
    final share = AppConfig.sitePage('job.php', ur: ur).replace(queryParameters: {'id': '${job['id']}'});

    return Scaffold(
      appBar: AppBar(
        title: Text(ur ? 'ملازمت' : 'Job', style: const TextStyle(fontWeight: FontWeight.w800)),
        actions: [
          IconButton(
            tooltip: ur ? 'واٹس ایپ پر شیئر کریں' : 'Share on WhatsApp',
            icon: const Icon(Icons.share_outlined),
            onPressed: () => _open(Uri.https('wa.me', '/', {'text': '${_s(job, 'title')}\n${_s(job, 'employer')}\n$share'})),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
        children: [
          Text(_s(job, 'title'), style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
          const SizedBox(height: 6),
          Wrap(spacing: 8, runSpacing: 4, crossAxisAlignment: WrapCrossAlignment.center, children: [Text(_s(job, 'employer')), _badge(context, job, ur)]),
          const SizedBox(height: 4),
          Text(
            [
              _s(job, 'area'),
              ?jobTimes(ur)[job['job_time']],
              if (open != null && job['open_to'] != 'any') ur ? 'صرف $open' : 'Only ${open.toLowerCase()}',
            ].join(' · '),
            style: muted,
          ),
          const SizedBox(height: 12),
          FormPart(
            ur ? 'آسامیاں' : 'Posts',
            children: [
              for (final p in jobPosts(job))
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(_s(p, 'name'), style: const TextStyle(fontWeight: FontWeight.w700)),
                          if (_s(p, 'needs').isNotEmpty) Text(_s(p, 'needs'), style: muted),
                          Text(
                            [?jobEducation(ur)[p['education']], if (_s(p, 'pay').isEmpty) ur ? 'تنخواہ بات چیت سے' : 'Pay to be discussed' else _s(p, 'pay')].join(' · '),
                            style: muted,
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(width: 10),
                    Text(ur ? '${p['seats']} درکار' : '${p['seats']} needed'),
                  ],
                ),
            ],
          ),
          const SizedBox(height: 12),
          FormPart(
            ur ? 'درخواست کا طریقہ' : 'How to apply',
            children: [
              Wrap(
                spacing: 8,
                children: [
                  Text(ur ? 'آخری تاریخ ${ltr(job['expires_at'])}' : 'Last date ${_s(job, 'expires_at')}'),
                  if (soon) Text(left, style: const TextStyle(color: DisColors.amber, fontWeight: FontWeight.w700)),
                ],
              ),
              if (link != null && (link.isScheme('https') || link.isScheme('http')))
                SizedBox(
                  width: double.infinity,
                  child: FilledButton(
                    style: disPrimaryButton(context),
                    onPressed: () => _open(link),
                    child: Text(_isGov(job) ? (ur ? 'سرکاری ویب سائٹ کھولیں' : 'Open official website') : (ur ? 'ویب سائٹ کھولیں' : 'Open website')),
                  ),
                ),
              if (apply['phone'] != null)
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    onPressed: () => DisLauncher.call(apply['phone']!),
                    icon: const Icon(Icons.call_rounded, size: 18),
                    label: Text('${ur ? 'کال کریں' : 'Call'} ${ltr(apply['phone'])}'),
                  ),
                ),
              if (apply['whatsapp'] != null)
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    onPressed: () => DisLauncher.whatsapp(apply['whatsapp']!),
                    icon: const Icon(Icons.chat_outlined, size: 18),
                    label: Text(ur ? 'واٹس ایپ' : 'WhatsApp'),
                  ),
                ),
              if (apply['address'] != null) Text(ur ? 'یہاں آئیں یا کاغذات بھیجیں: ${apply['address']}' : 'Visit or send papers to: ${apply['address']}'),
            ],
          ),
          const SizedBox(height: 12),
          Container(
            padding: const EdgeInsets.all(14),
            decoration: BoxDecoration(color: DisColors.amber.withValues(alpha: dark ? 0.16 : 0.1), borderRadius: BorderRadius.circular(14)),
            child: Text.rich(
              TextSpan(
                children: [
                  TextSpan(text: ur ? 'ملازمت حاصل کرنے کے لیے کبھی پیسے نہ دیں۔ ' : 'Never pay money to get a job. ', style: const TextStyle(fontWeight: FontWeight.w800)),
                  TextSpan(
                    text: _isGov(job)
                        ? (ur ? 'کوئی فیس یا کاغذات بھیجنے سے پہلے سرکاری ویب سائٹ دیکھیں۔' : 'Check the official website before you send any fee or papers.')
                        : (ur ? 'آجر سے ملنے سے پہلے اصل کاغذات نہ بھیجیں۔' : 'Do not send original papers before you have met the employer.'),
                  ),
                ],
              ),
              style: const TextStyle(height: 1.45),
            ),
          ),
          if (_s(job, 'description').isNotEmpty) ...[
            const SizedBox(height: 12),
            FormPart(ur ? 'تفصیل' : 'Details', children: [Text(_s(job, 'description'), style: const TextStyle(height: 1.5))]),
          ],
          if (photos.isNotEmpty || _s(job, 'source').isNotEmpty) ...[
            const SizedBox(height: 12),
            FormPart(
              ur ? 'اشتہار' : 'Advertisement',
              children: [
                for (final (i, f) in photos.indexed)
                  Semantics(
                    button: true,
                    label: ur ? 'اشتہار کی تصویر ${i + 1}' : 'Advertisement picture ${i + 1}',
                    child: GestureDetector(
                      onTap: () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => _PictureScreen(api: api, file: f))),
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(12),
                        child: ConstrainedBox(constraints: const BoxConstraints(maxHeight: 420), child: jobPicture(api, f)),
                      ),
                    ),
                  ),
                if (_s(job, 'source').isNotEmpty) Text('${ur ? 'ماخذ' : 'From'}: ${_s(job, 'source')}', style: muted),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// A job picture from the server. The login goes along because a waiting job's picture is only for its poster.
Widget jobPicture(DisApiClient api, String file, {double? size}) => Image.network(
      api.photoUrl(file),
      headers: api.photoHeaders,
      width: size,
      height: size,
      fit: size == null ? BoxFit.contain : BoxFit.cover,
      errorBuilder: (_, _, _) => SizedBox(width: size, height: size ?? 80, child: const Center(child: Icon(Icons.broken_image_outlined))),
    );

/// Full size, with pinch to zoom: newspaper print is small.
class _PictureScreen extends StatelessWidget {
  final DisApiClient api;
  final String file;
  const _PictureScreen({required this.api, required this.file});

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Colors.black,
        appBar: AppBar(backgroundColor: Colors.black, foregroundColor: Colors.white),
        body: InteractiveViewer(maxScale: 6, child: Center(child: jobPicture(api, file))),
      );
}

class JobsTab extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final VoidCallback onPost;
  const JobsTab({super.key, required this.api, required this.isUr, required this.onPost});

  @override
  State<JobsTab> createState() => _JobsTabState();
}

class _JobsTabState extends State<JobsTab> {
  bool _loading = true;
  bool _offline = false;
  List<Map<String, dynamic>> _items = [];
  List<String> _areas = [];
  Map<String, dynamic> _counts = {};
  int _total = 0;
  int _request = 0;
  Timer? _typing;
  final _q = TextEditingController();
  final Map<String, String> _filter = {};

  bool get _filtered => _q.text.trim().isNotEmpty || _filter.values.any((v) => v.isNotEmpty);

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _typing?.cancel();
    _q.dispose();
    super.dispose();
  }

  /// [more] adds the next page; otherwise the list starts again.
  Future<void> _load({bool more = false}) async {
    final mine = ++_request; // a slow older answer must not replace a newer one
    if (!more) setState(() => _loading = true);
    Map<String, dynamic>? res;
    var offline = false;
    try {
      res = await widget.api.jobs({'q': _q.text.trim(), ..._filter, 'page': more ? '${_items.length ~/ 20 + 1}' : '1'});
      if (!more && !_filtered) await OfflineCache.save('jobs', res);
    } catch (_) {
      offline = true;
      if (!more && !_filtered) res = (await OfflineCache.load('jobs'))?.data;
    }
    if (!mounted || mine != _request) return;
    setState(() {
      _loading = false;
      _offline = offline;
      if (more && res == null) return;
      final got = (res?['items'] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map));
      final seen = {if (more) for (final j in _items) j['id']};
      _items = [if (more) ..._items, ...got.where((j) => !seen.contains(j['id']))];
      _total = more && got.isEmpty ? _items.length : res?['total'] as int? ?? _items.length;
      _areas = (res?['areas'] as List? ?? _areas).map((e) => '$e').toList();
      _counts = Map<String, dynamic>.from(res?['counts'] as Map? ?? {});
    });
  }

  void _set(String key, String value) {
    _filter[key] = value;
    _load();
  }

  Widget _drop(String key, String all, Map<String, String> options) {
    final chosen = _filter[key] ?? '';
    final active = chosen.isNotEmpty;
    return PopupMenuButton<String>(
      tooltip: all,
      onSelected: (v) => _set(key, v),
      itemBuilder: (_) => [
        PopupMenuItem(value: '', child: Text(all)),
        for (final e in options.entries) PopupMenuItem(value: e.key, child: Text(e.value)),
      ],
      child: _pill(active ? options[chosen] ?? chosen : all, active, icon: Icons.expand_more_rounded),
    );
  }

  Widget _pill(String label, bool active, {IconData? icon}) {
    final theme = Theme.of(context);
    final fg = active ? disAccent(context) : theme.colorScheme.onSurface;
    return Container(
      constraints: const BoxConstraints(minHeight: 40),
      padding: const EdgeInsets.symmetric(horizontal: 12),
      decoration: BoxDecoration(
        color: active ? disAccent(context).withValues(alpha: 0.12) : theme.cardTheme.color ?? theme.colorScheme.surface,
        borderRadius: BorderRadius.circular(11),
        border: Border.all(color: active ? disAccent(context) : theme.colorScheme.outlineVariant),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(label, style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5, color: fg)),
          if (icon != null) Icon(icon, size: 18, color: fg),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final post = FilledButton.icon(
      style: disPrimaryButton(context),
      onPressed: widget.onPost,
      icon: const Icon(Icons.add_rounded, size: 18),
      label: Text(ur ? 'ملازمت کا اشتہار دیں' : 'Post a job'),
    );
    final tabs = {
      '': ur ? 'سب' : 'All',
      'government': ur ? 'سرکاری' : 'Government',
      'private': ur ? 'دکانیں اور نجی' : 'Shops and private',
      'closing': ur ? 'اس ہفتے آخری تاریخ' : 'Closing this week',
    };
    Widget row(List<Widget> children) => SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          child: Row(children: [for (final c in children) Padding(padding: const EdgeInsetsDirectional.only(end: 8), child: c)]),
        );
    final empty = _offline
        ? (ur ? 'انٹرنیٹ نہیں ہے۔ دوبارہ کوشش کریں۔' : 'No internet connection. Please try again.')
        : _filtered
            ? (ur ? 'اس وقت ایسی کوئی ملازمت موجود نہیں۔' : 'No live job matches that right now.')
            : (ur ? 'ابھی کوئی ملازمت پوسٹ نہیں ہوئی۔' : 'No jobs posted right now.');
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 2, 16, 24),
        children: [
          Align(alignment: AlignmentDirectional.centerEnd, child: post),
          const SizedBox(height: 10),
          TextField(
            controller: _q,
            maxLength: 100,
            textInputAction: TextInputAction.search,
            decoration: InputDecoration(
              hintText: ur ? 'ملازمت، دکان یا دفتر' : 'Job, shop or office',
              prefixIcon: const Icon(Icons.search_rounded),
              counterText: '',
            ),
            onChanged: (_) {
              _typing?.cancel();
              _typing = Timer(const Duration(milliseconds: 450), _load);
            },
          ),
          const SizedBox(height: 10),
          row([
            _drop('type', ur ? 'ہر قسم کا کام' : 'All work', jobTypes(ur)),
            _drop('area', ur ? 'تمام علاقے' : 'All areas', {for (final a in _areas) a: a}),
            _drop('time', ur ? 'کوئی بھی وقت' : 'Any job time', jobTimes(ur)),
          ]),
          const SizedBox(height: 8),
          row([
            for (final e in tabs.entries)
              Semantics(
                button: true,
                selected: (_filter['tab'] ?? '') == e.key,
                child: InkWell(
                  borderRadius: BorderRadius.circular(11),
                  onTap: () => _set('tab', e.key),
                  child: _pill('${e.value} ${_counts[e.key.isEmpty ? 'all' : e.key] ?? ''}'.trim(), (_filter['tab'] ?? '') == e.key),
                ),
              ),
          ]),
          const SizedBox(height: 12),
          if (_offline && _items.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Text(ur ? 'انٹرنیٹ نہیں ہے۔ یہ پہلے سے محفوظ ملازمتیں ہیں۔' : 'No internet. These jobs were saved earlier.', style: theme.textTheme.bodySmall),
            ),
          if (_loading)
            const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator()))
          else if (_items.isEmpty)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 36, horizontal: 16),
              child: Column(
                children: [
                  Icon(Icons.work_outline_rounded, size: 34, color: theme.colorScheme.onSurfaceVariant),
                  const SizedBox(height: 10),
                  Text(empty, textAlign: TextAlign.center),
                  if (_filtered)
                    TextButton(
                      onPressed: () {
                        _q.clear();
                        _filter.clear();
                        _load();
                      },
                      child: Text(ur ? 'تمام ملازمتیں دیکھیں' : 'See all jobs'),
                    ),
                ],
              ),
            )
          else
            for (final j in _items) Padding(padding: const EdgeInsets.only(bottom: 10), child: JobCard(job: j, api: widget.api, isUr: ur)),
          if (!_loading && _items.length < _total)
            OutlinedButton(onPressed: () => _load(more: true), child: Text(ur ? 'مزید دکھائیں' : 'Show more')),
        ],
      ),
    );
  }
}

/// The job form. [old] with an id is corrected; with status 'copy' it is the closed job a new one starts from; with only a
/// business_id it is a new job for that shop. [shops] are the person's approved ones.
EntryForm jobForm({
  required DisApiClient api,
  required bool ur,
  required List<Map<String, dynamic>> shops,
  required Map<String, dynamic>? old,
  required String expiry,
  required Widget Function(EntryFormState f) until,
  String? reason,
}) {
  final id = old?['id'] as int?;
  final copy = old?['status'] == 'copy';
  final byId = {for (final s in shops) '${s['id']}': s};
  final shop = byId['${old?['business_id']}'] ?? (id == null && shops.isNotEmpty ? shops.first : null);
  final apply = id == null ? {'phone': _s(shop ?? const {}, 'phone')} : jobApply(old!);
  final kinds = {...jobKinds(ur)}..removeWhere((k, _) => k == 'shop' && shops.isEmpty);
  final kind = id == null ? (shop == null ? 'private' : 'shop') : _s(old!, 'kind');
  final posts = id == null ? [const <String, dynamic>{}] : jobPosts(old!);
  final optional = ur ? ' (اختیاری)' : ' (optional)';

  Widget post(EntryFormState f, List<String> rows, int i) {
    final r = rows[i];
    return Container(
      key: ValueKey('post-$r'),
      padding: const EdgeInsets.fromLTRB(14, 6, 14, 14),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: Theme.of(f.context).colorScheme.outlineVariant),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            height: 44,
            child: Row(
              children: [
                Expanded(child: Text(ur ? 'آسامی ${i + 1}' : 'Post ${i + 1}', style: const TextStyle(fontWeight: FontWeight.w700))),
                if (rows.length > 1)
                  TextButton(onPressed: () => f.set('rows', ([...rows]..removeAt(i)).join(',')), child: Text(ur ? 'ہٹائیں' : 'Remove')),
              ],
            ),
          ),
          for (final field in [
            f.text('p${r}_name', ur ? 'آسامی کا نام' : 'Post name', min: 2, max: 150, hint: ur ? 'سیلزمین، ڈرائیور، استاد…' : 'Salesman, driver, teacher…'),
            f.pick('p${r}_type', ur ? 'کام کی قسم' : 'Type of work', jobTypes(ur)),
            f.text('p${r}_seats', ur ? 'کتنے افراد چاہییں' : 'People needed', max: 4, keyboard: TextInputType.number),
            f.pick('p${r}_education', ur ? 'تعلیم' : 'Education', jobEducation(ur)),
            f.text('p${r}_pay', (ur ? 'تنخواہ' : 'Salary') + optional, min: 0, max: 60, hint: ur ? '25,000 روپے ماہانہ' : 'Rs 25,000 a month'),
            f.text('p${r}_needs', (ur ? 'تجربہ یا ہنر' : 'Experience or skills') + optional, min: 0, max: 200),
          ])
            Padding(padding: const EdgeInsets.only(bottom: 12), child: field),
        ],
      ),
    );
  }

  return EntryForm(
    title: id == null || copy ? (ur ? 'ملازمت کا اشتہار دیں' : 'Post a job') : (ur ? 'ملازمت میں ترمیم' : 'Edit job'),
    sendLabel: ur ? 'جائزے کے لیے بھیجیں' : 'Send for review',
    isUr: ur,
    reason: reason,
    initial: {
      'kind': kinds.containsKey(kind) ? kind : 'private',
      'business_id': shop == null ? '' : '${shop['id']}',
      'employer': _s(old ?? const {}, 'employer'),
      'area': id == null ? _s(shop ?? const {}, 'area') : _s(old!, 'area'),
      'source': _s(old ?? const {}, 'source'),
      'description': _s(old ?? const {}, 'description'),
      'job_time': jobTimes(ur).containsKey(old?['job_time']) ? _s(old!, 'job_time') : 'full',
      'open_to': jobOpenTo(ur).containsKey(old?['open_to']) ? _s(old!, 'open_to') : 'any',
      for (final k in ['phone', 'whatsapp', 'address', 'website']) k: apply[k] ?? '',
      'expires_at': expiry,
      'keep': id == null ? '' : jobPhotos(old!).join(','),
      'rows': [for (final (i, _) in posts.indexed) '${i + 1}'].join(','),
      for (final (i, p) in posts.indexed) ...{
        for (final k in ['name', 'type', 'needs', 'pay']) 'p${i + 1}_$k': _s(p, k),
        'p${i + 1}_seats': '${p['seats'] ?? 1}',
        'p${i + 1}_education': '${p['education'] ?? 'any'}',
      },
    },
    parts: (f) {
      final rows = f.value('rows').split(',');
      final next = rows.map(int.parse).reduce((a, b) => a > b ? a : b) + 1;
      return [
        FormPart(
          ur ? 'ملازمت کون دے رہا ہے' : 'Who is hiring',
          children: [
            f.pick('kind', ur ? 'ملازمت کون دے رہا ہے' : 'Who is hiring', kinds),
            if (f.value('kind') == 'shop')
              f.pick('business_id', ur ? 'میری دکان' : 'My shop', {for (final e in byId.entries) e.key: _s(e.value, 'name')}, onPicked: (was, now) {
                for (final k in ['area', 'phone']) { // the new shop's own details, unless the person typed something else
                  if (f.value(k).isEmpty || f.value(k) == _s(byId[was] ?? const {}, k)) f.set(k, _s(byId[now]!, k));
                }
              })
            else
              f.text('employer', ur ? 'آجر، دکان یا دفتر' : 'Employer, shop or office', min: 2, max: 150),
            f.text('area', ur ? 'علاقہ / محلہ' : 'Area / Mohalla', min: 2, max: 100),
          ],
        ),
        FormPart(
          ur ? 'اشتہار کی تصویر' : 'Advertisement picture',
          help: ur
              ? 'اگر چھپا ہوا یا اخبار کا اشتہار ہے تو یہاں لگائیں۔ یہ سب کو نظر آئے گا۔'
              : 'If you have a printed or newspaper advertisement, add it here. Everyone will see it.',
          children: [
            f.photos(max: 3, saved: (file) => jobPicture(api, file, size: 84)),
            f.text('source', (ur ? 'یہ اشتہار کہاں سے ہے؟' : 'Where is it from?') + optional, min: 0, max: 150, hint: ur ? 'اخبار اور تاریخ، یا ویب سائٹ' : 'Newspaper and date, or website'),
          ],
        ),
        FormPart(
          ur ? 'آسامیاں' : 'Posts',
          help: ur ? 'اشتہار کی ہر آسامی لکھیں تاکہ لوگ اور لہر اسے تلاش کر سکیں۔' : 'Write each post in the advertisement, so people and Lehar can find it.',
          children: [
            for (final (i, _) in rows.indexed) post(f, rows, i),
            if (rows.length < 20)
              OutlinedButton.icon(
                onPressed: () {
                  f.set('p${next}_seats', '1');
                  f.set('p${next}_education', 'any');
                  f.set('rows', [...rows, '$next'].join(','));
                },
                icon: const Icon(Icons.add_rounded, size: 18),
                label: Text(ur ? 'ایک اور آسامی شامل کریں' : 'Add another post'),
              ),
          ],
        ),
        FormPart(
          ur ? 'کام اور تفصیل' : 'Work and details',
          help: ur ? 'یہ اوپر کی تمام آسامیوں کے لیے ہے۔' : 'These are for all the posts above.',
          children: [
            f.pick('job_time', ur ? 'کام کا وقت' : 'Job time', jobTimes(ur)),
            f.pick('open_to', ur ? 'کون درخواست دے سکتا ہے' : 'Open to', jobOpenTo(ur)),
            f.text('description', ur ? 'تفصیل' : 'Details', min: f.hasPhotos ? 0 : 20, max: 3000, lines: 4, hint: ur ? 'ذمہ داریاں، دن اور اوقات، عمر، کھانا یا رہائش' : 'Duties, days and hours, age, meals or a room'),
          ],
        ),
        FormPart(
          ur ? 'درخواست کا طریقہ' : 'How to apply',
          help: ur ? 'کم از کم ایک ضرور لکھیں۔ منظوری کے بعد یہ سب کو نظر آئیں گے۔' : 'Fill in at least one. Everyone sees these once the job is live.',
          children: [
            f.text('phone', ur ? 'فون نمبر' : 'Phone number', min: 0, max: 20, hint: '0300-1234567', keyboard: TextInputType.phone),
            f.text('whatsapp', ur ? 'واٹس ایپ' : 'WhatsApp', min: 0, max: 20, hint: '0300-1234567', keyboard: TextInputType.phone),
            f.text('address', ur ? 'آنے یا کاغذات بھیجنے کا پتہ' : 'Address to visit or send papers', min: 0, max: 200),
            f.text('website', ur ? 'ویب سائٹ کا لنک' : 'Website link', min: 0, max: 255, hint: 'https://', keyboard: TextInputType.url),
            until(f),
          ],
        ),
      ];
    },
    send: (v) {
      final rows = v['rows']!.split(',');
      final had = id == null ? const <String>[] : jobPhotos(old!);
      final keep = v['keep']!.split(',');
      return api.sendJob(
        {
          for (final k in ['kind', 'business_id', 'employer', 'area', 'source', 'job_time', 'open_to', 'description', 'phone', 'whatsapp', 'address', 'website', 'expires_at'])
            k: v[k] ?? '',
          for (final (i, r) in rows.indexed)
            for (final k in ['name', 'type', 'seats', 'education', 'pay', 'needs']) 'p${i + 1}_$k': v['p${r}_$k'] ?? '',
          'drop': had.where((f) => !keep.contains(f)).join(','),
        },
        id: copy ? null : id,
        copyOf: copy ? id : null,
        photoPaths: (v['photos'] ?? '').split('\n').where((p) => p.isNotEmpty).toList(),
      );
    },
  );
}
