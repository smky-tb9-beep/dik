import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';
import '../widgets/business_card.dart';
import '../widgets/details_fields.dart';
import '../widgets/entry_form.dart';
import '../widgets/status_dot.dart';
import 'check_screen.dart';
import 'donors_screen.dart';
import 'rates_screen.dart';
import 'jobs_screen.dart';
import 'notices_screen.dart';

class AccountScreen extends StatefulWidget {
  final DisApiClient api;
  final List<Map<String, dynamic>> categories;
  final bool isUr;
  final VoidCallback onAuthChanged;

  /// Form to open first: 'business', 'blood', 'donor', 'jobs' or 'notices'. A guest logs in before it.
  final String? open;

  const AccountScreen({
    super.key,
    required this.api,
    required this.categories,
    required this.isUr,
    required this.onAuthChanged,
    this.open,
  });

  @override
  State<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends State<AccountScreen> {
  bool _isRegister = false;
  bool _loading = false;
  Map<String, dynamic>? _profile;
  late String? _open = widget.open;
  final Set<String> _uses = {};
  String? _error;

  final _nameCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _passCtrl = TextEditingController();
  final _areaCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    if (widget.api.isLoggedIn) _loadProfile();
  }

  @override
  void dispose() {
    _nameCtrl.dispose();
    _emailCtrl.dispose();
    _passCtrl.dispose();
    _areaCtrl.dispose();
    _phoneCtrl.dispose();
    super.dispose();
  }

  Future<void> _persistToken(String? token) async {
    final prefs = await SharedPreferences.getInstance();
    if (token == null || token.isEmpty) {
      await prefs.remove('dis_bearer_token');
    } else {
      await prefs.setString('dis_bearer_token', token);
    }
    widget.onAuthChanged();
  }

  Future<void> _loadProfile() async {
    setState(() => _loading = true);
    try {
      final data = await widget.api.me();
      if (!mounted) return;
      setState(() {
        _profile = data;
        _loading = false;
      });
      final open = _open;
      _open = null;
      if (open != null) _openForm(open);
    } catch (e) {
      if (e is ApiException && e.statusCode == 401) {
        widget.api.bearerToken = null;
        await _persistToken(null);
      }
      if (!mounted) return;
      setState(() {
        _profile = null;
        _loading = false;
      });
    }
  }

  Future<void> _submitAuth() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      if (_isRegister) {
        await widget.api.register(
          name: _nameCtrl.text.trim(),
          email: _emailCtrl.text.trim(),
          password: _passCtrl.text,
          area: _areaCtrl.text.trim(),
          phone: _phoneCtrl.text.trim(),
          uses: _uses,
        );
        // One tick leads straight to its form, as on the website.
        final picked = _uses.length == 1 ? _uses.first : null;
        _open ??= const {'business': 'business', 'donor': 'donor', 'hire': 'jobs'}[picked];
      } else {
        await widget.api.login(_emailCtrl.text.trim(), _passCtrl.text);
      }
      _passCtrl.clear(); // it would still be in the box after logging out
      await _persistToken(widget.api.bearerToken);
      await _loadProfile();
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e.toString();
      });
    }
  }

  Future<void> _logout() async {
    setState(() => _loading = true);
    await widget.api.logout();
    await _persistToken(null);
    if (!mounted) return;
    setState(() {
      _profile = null;
      _loading = false;
    });
  }

  Future<void> _deleteAccount(bool ur) async {
    final password = await showDialog<String>(
      context: context,
      builder: (_) => _DeleteAccountDialog(isUr: ur),
    );
    if (password == null || !mounted) return;
    setState(() => _loading = true);
    try {
      await widget.api.deleteAccount(password);
      await _persistToken(null);
      if (!mounted) return;
      setState(() {
        _profile = null;
        _loading = false;
      });
      _snack(ur
          ? 'آپ کا اکاؤنٹ اور اس کا ڈیٹا حذف کر دیا گیا ہے۔'
          : 'Your account and its data have been deleted.');
    } catch (e) {
      if (!mounted) return;
      setState(() => _loading = false);
      _snack(e.toString());
    }
  }

  void _snack(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    return Scaffold(
      appBar: AppBar(
        title: Text(
          ur ? 'میرا اکاؤنٹ' : 'My Account',
          style: const TextStyle(fontWeight: FontWeight.w800),
        ),
        actions: [
          if (widget.api.isLoggedIn)
            IconButton(
              tooltip: ur ? 'لاگ آؤٹ' : 'Log out',
              onPressed: _loading ? null : _logout,
              icon: const Icon(Icons.logout_rounded),
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : !widget.api.isLoggedIn
              ? _buildAuthForm(context, ur)
              : _profile != null
                  ? _buildDashboard(context, ur)
                  : Center(
                      child: Column(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Text(ur ? 'آپ کا اکاؤنٹ نہیں کھل سکا۔' : 'Could not load your account.'),
                          const SizedBox(height: 12),
                          FilledButton(
                            style: disPrimaryButton(context),
                            onPressed: _loadProfile,
                            child: Text(ur ? 'دوبارہ کوشش کریں' : 'Try again'),
                          ),
                        ],
                      ),
                    ),
    );
  }

  Widget _buildAuthForm(BuildContext context, bool ur) {
    final theme = Theme.of(context);
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        const SizedBox(height: 8),
        Text(
          _isRegister
              ? (ur ? 'نیا اکاؤنٹ بنائیں' : 'Create an account')
              : (ur ? 'اپنا ڈیرہ میں لاگ ان کریں' : 'Sign in to Apna Dera'),
          style: theme.textTheme.headlineSmall?.copyWith(
            fontWeight: FontWeight.w800,
          ),
        ),
        const SizedBox(height: 6),
        Text(
          ur
              ? 'کاروبار شامل کریں، خون عطیہ دہندہ بنیں، ملازمت یا اعلان پوسٹ کریں۔'
              : 'Submit businesses, manage your donor profile, or post jobs & notices.',
          style: theme.textTheme.bodyMedium?.copyWith(
            color: theme.colorScheme.onSurfaceVariant,
          ),
        ),
        const SizedBox(height: 20),
        if (_isRegister) ...[
          TextField(
            controller: _nameCtrl,
            decoration: InputDecoration(labelText: ur ? 'پورا نام' : 'Full Name'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _areaCtrl,
            decoration: InputDecoration(
              labelText: ur ? 'علاقہ (مثلاً صدر)' : 'Area (e.g. Saddar)',
            ),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _phoneCtrl,
            keyboardType: TextInputType.phone,
            textDirection: TextDirection.ltr,
            decoration: InputDecoration(
              labelText: ur ? 'فون نمبر' : 'Phone number',
              hintText: '0300-1234567',
              helperText: ur ? 'یہ نمبر صرف ہماری ٹیم دیکھتی ہے۔' : 'Only our team sees this number.',
            ),
          ),
          const SizedBox(height: 12),
        ],
        TextField(
          controller: _emailCtrl,
          keyboardType: TextInputType.emailAddress,
          decoration: InputDecoration(labelText: ur ? 'ای میل' : 'Email'),
        ),
        const SizedBox(height: 12),
        TextField(
          controller: _passCtrl,
          obscureText: true,
          decoration: InputDecoration(
            labelText: ur ? 'پاس ورڈ (کم از کم 8 حروف)' : 'Password (min 8 chars)',
          ),
        ),
        if (_isRegister) ...[
          const SizedBox(height: 16),
          UsesPicker(selected: _uses, isUr: ur, onChanged: () => setState(() {})),
        ],
        const SizedBox(height: 20),
        if (_error != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: Semantics(liveRegion: true, child: ReasonBox(_error!)),
          ),
        FilledButton(
          onPressed: _submitAuth,
          style: disPrimaryButton(context),
          child: Text(
            _isRegister
                ? (ur ? 'اکاؤنٹ بنائیں' : 'Create Account')
                : (ur ? 'لاگ ان' : 'Sign In'),
          ),
        ),
        const SizedBox(height: 12),
        TextButton(
          onPressed: () => setState(() {
            _isRegister = !_isRegister;
            _error = null;
          }),
          child: Text(
            _isRegister
                ? (ur ? 'پہلے سے اکاؤنٹ ہے؟ لاگ ان کریں' : 'Already have an account? Sign in')
                : (ur ? 'نیا اکاؤنٹ بنائیں' : 'Need an account? Register'),
          ),
        ),
        TextButton(
          onPressed: () => DisLauncher.privacyPolicy(ur),
          child: Text(ur ? 'رازداری کی پالیسی' : 'Privacy policy'),
        ),
      ],
    );
  }

  List<Map<String, dynamic>> _list(String key) =>
      (_profile![key] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList();

  Map<String, dynamic> get _user => Map<String, dynamic>.from(_profile!['user'] as Map);

  Map<String, dynamic>? get _donor =>
      _profile!['donor'] is Map ? Map<String, dynamic>.from(_profile!['donor'] as Map) : null;

  Widget _buildDashboard(BuildContext context, bool ur) {
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.45);
    final user = _user;
    final donor = _donor;
    final donorLive = donor != null && donor['status'] == 'approved' && '${donor['hidden']}' != '1';
    final help = _list('blood_for_me').where((r) => !bloodEnded(r)).toList();
    final asks = [
      for (final r in _list('blood')) {...r, 'page': 'blood', 'title': bloodTitle(r, ur), 'ends_at': r['needed_at']},
    ];
    final listings = _list('listings');
    final claims = _list('claims');
    final posts = [
      for (final p in _list('jobs')) {...p, 'page': 'jobs'},
      for (final p in _list('notices')) {...p, 'page': 'notices'},
    ]..sort((a, b) => '${b['created_at']}'.compareTo('${a['created_at']}'));
    final approved = listings.where((b) => b['status'] == 'approved').length;
    final waiting = [...listings, ...claims].any((b) => b['status'] == 'pending');
    final fix = ur ? 'درست کر کے دوبارہ بھیجیں' : 'Fix and resend';
    final edit = ur ? 'ترمیم' : 'Edit';
    final noPhone = '${user['phone'] ?? ''}'.isEmpty;

    Widget label(String text, [List<Widget> actions = const []]) => Padding(
          padding: const EdgeInsets.only(top: 22, bottom: 6),
          child: Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(text, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
              Wrap(children: actions),
            ],
          ),
        );
    Widget link(String text, VoidCallback onTap, {Color? color}) => TextButton(
          style: TextButton.styleFrom(
            foregroundColor: color ?? disAccent(context),
            minimumSize: const Size(0, 48),
            padding: const EdgeInsets.symmetric(horizontal: 12),
          ),
          onPressed: onTap,
          child: Text(text, style: const TextStyle(fontWeight: FontWeight.w700)),
        );
    Widget entry({
      required IconData icon,
      required Color color,
      required String title,
      String? sub,
      Widget? lead,
      Widget? status,
      String? reason,
      List<Widget> actions = const [],
    }) =>
        Padding(
          padding: const EdgeInsets.fromLTRB(14, 14, 14, 10),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              lead ??
                  Container(
                    width: 42,
                    height: 42,
                    decoration: BoxDecoration(color: color.withValues(alpha: 0.13), borderRadius: BorderRadius.circular(11)),
                    child: Icon(icon, size: 21, color: color),
                  ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15.5)),
                    if (sub != null) Text(sub, style: muted),
                    if (status != null) Padding(padding: const EdgeInsets.only(top: 5), child: status),
                    if (reason != null)
                      Padding(padding: const EdgeInsets.only(top: 8), child: ReasonBox('${ur ? 'وجہ' : 'Reason'}: $reason')),
                    if (actions.isNotEmpty) Transform.translate(offset: Offset(ur ? 12 : -12, 0), child: Wrap(children: actions)),
                  ],
                ),
              ),
            ],
          ),
        );
    Widget sheet(List<Widget> rows) => Card(
          child: Column(
            children: [
              for (final (i, r) in rows.indexed) ...[if (i > 0) const Divider(height: 1), r],
            ],
          ),
        );
    String? reasonOf(Map<String, dynamic> m) => m['status'] == 'rejected' ? m['reject_reason']?.toString() : null;

    return RefreshIndicator(
      onRefresh: _loadProfile,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 28),
        children: [
          Row(
            children: [
              CircleAvatar(
                radius: 28,
                backgroundColor: disAccent(context),
                foregroundColor: theme.brightness == Brightness.dark ? DisColors.slate900 : Colors.white,
                child: Text(
                  '${user['name']}'.characters.take(1).toString().toUpperCase(),
                  style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 20),
                ),
              ),
              const SizedBox(width: 14),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('${user['name']}', style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
                    Text([user['area'], if (!noPhone) ltr(user['phone'])].join(' · '), style: muted),
                  ],
                ),
              ),
              link(edit, () => _openForm('details')),
            ],
          ),
          if (noPhone)
            Padding(
              padding: const EdgeInsets.only(top: 14),
              child: Card(
                child: ListTile(
                  leading: Icon(Icons.phone_outlined, color: disAccent(context)),
                  title: Text(ur ? 'فون نمبر شامل کریں' : 'Add phone number', style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text(ur
                      ? 'یہ صرف ہماری ٹیم دیکھتی ہے، تاکہ آپ کی بھیجی ہوئی چیز کی جانچ ہو سکے۔'
                      : 'Only our team sees it, to check what you send.'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => _openForm('details'),
                ),
              ),
            ),
          if (donor?['state'] == 'ask')
            Padding(
              padding: const EdgeInsets.only(top: 14),
              child: FormPart(
                ur ? 'کیا آپ اب بھی خون دے سکتے ہیں؟' : 'Can you still give blood?',
                help: ur
                    ? 'آپ نے آخری بار 6 ماہ پہلے بتایا تھا۔ جواب دینے تک آپ کا نام چھپا رہے گا۔'
                    : 'You last told us 6 months ago. Your name is hidden until you answer.',
                children: [
                  Wrap(
                    spacing: 10,
                    children: [
                      FilledButton(style: disPrimaryButton(context), onPressed: () => _canGive(true), child: Text(ur ? 'جی ہاں' : 'Yes, I can')),
                      OutlinedButton(onPressed: () => _canGive(false), child: Text(ur ? 'ابھی نہیں' : 'Not now')),
                    ],
                  ),
                ],
              ),
            ),
          if (help.isNotEmpty) ...[
            label(ur ? 'خون کی درخواستیں جن میں آپ مدد کر سکتے ہیں' : 'Blood needed that you can help with'),
            for (final r in help) Padding(padding: const EdgeInsets.only(bottom: 8), child: BloodCard(request: r, api: widget.api, isUr: ur)),
          ],
          label(ur ? 'میرے کاروبار' : 'My businesses', [
            link(ur ? 'کاروبار شامل کریں' : 'Add business', () => _openForm('business')),
          ]),
          if (listings.isEmpty && claims.isEmpty)
            sheet([
              Padding(
                padding: const EdgeInsets.all(18),
                child: Text(ur ? 'ابھی آپ کا کوئی کاروبار نہیں۔' : 'You have no businesses yet.', style: muted),
              ),
            ])
          else if (listings.isNotEmpty)
            sheet([
              for (final b in listings)
                entry(
                  icon: disCategoryIcon(_categoryIcon(b['category'])),
                  color: disCategoryStyle(_categoryIcon(b['category'])).fg,
                  title: '${b['name']}',
                  sub: [b['category_label'], if ('${b['area'] ?? ''}'.isNotEmpty) b['area']].join(' · '),
                  status: StatusDot.of(b, ur),
                  reason: reasonOf(b),
                  actions: [
                    link(b['status'] == 'rejected' ? fix : edit, () => _openForm('business', b)),
                    if (b['status'] == 'approved') link(ur ? 'ملازمت کا اشتہار دیں' : 'Post a job', () => _openForm('jobs', {'business_id': b['id']})),
                  ],
                ),
            ]),
          if (claims.isNotEmpty) ...[
            label(ur ? 'میرے دعوے' : 'My claims'),
            sheet([
              for (final c in claims)
                entry(
                  icon: Icons.verified_outlined,
                  color: DisColors.teal,
                  title: '${c['business_name']}',
                  sub: c['status'] == 'rejected' && c['has_owner'] == true
                      ? (ur ? 'اس کاروبار کا مالک پہلے سے موجود ہے۔' : 'This business already has an owner.')
                      : null,
                  status: StatusDot.of(c, ur),
                  reason: c['has_owner'] == true ? null : reasonOf(c),
                  actions: [
                    if (c['status'] == 'rejected' && c['has_owner'] != true) link(fix, () => _openForm('claim', c)),
                  ],
                ),
            ]),
          ],
          label(ur ? 'میری ملازمتیں اور اعلانات' : 'My jobs and notices', [
            link(ur ? 'ملازمت کا اشتہار دیں' : 'Post a job', () => _openForm('jobs')),
            link(ur ? 'اعلان کریں' : 'Post a notice', () => _openForm('notices')),
          ]),
          sheet([
            if (posts.isEmpty)
              Padding(
                padding: const EdgeInsets.all(18),
                child: Text(ur ? 'ابھی کچھ پوسٹ نہیں کیا۔' : 'Nothing posted yet.', style: muted),
              ),
            for (final p in posts)
              entry(
                icon: p['page'] == 'jobs' ? Icons.work_outline_rounded : noticeLook(p).$1,
                color: p['page'] == 'jobs' ? DisColors.blue : noticeLook(p).$2,
                title: '${p['title']}',
                sub: p['page'] == 'jobs'
                    ? '${ur ? 'ملازمت' : 'Job'} · ${ur ? 'آخری تاریخ' : 'Show until'} ${ltr(p['expires_at'])}'
                    : '${noticeKind(p, ur)} · ${noticeWhen(p, ur)}',
                status: StatusDot.of(p, ur),
                reason: reasonOf(p),
                actions: [
                  if (p['status'] == 'pending' || p['status'] == 'rejected')
                    link(p['status'] == 'rejected' ? fix : edit, () => _openForm('${p['page']}', p)),
                  if (p['status'] == 'filled' || p['status'] == 'solved' || p['status'] == 'removed' || (p['status'] == 'approved' && StatusDot.expired(p)))
                    link(ur ? 'دوبارہ پوسٹ کریں' : 'Post again', () => _openForm('${p['page']}', {...p, 'status': 'copy'})),
                  if (p['status'] == 'approved' && !StatusDot.expired(p)) ...[
                    if (p['page'] == 'jobs') link(ur ? 'بھرتی مکمل ہو گئی' : 'Mark as filled', () => _fill(p)),
                    if (p['type'] == 'lost') link(ur ? 'مل گئی / مسئلہ حل' : 'Found / solved', () => _solve(p)),
                    if ((p['page'] == 'jobs' || noticeExtends(p) != null) && '${p['expires_at']}'.compareTo(isoDate(_lastDate())) < 0) link(ur ? 'تاریخ بڑھائیں' : 'Extend', () => _extend(p)),
                  ],
                  if (p['status'] == 'approved' && !StatusDot.expired(p))
                    link(ur ? 'ہٹا دیں' : 'Take down', () => _takeDown(p), color: DisColors.danger),
                ],
              ),
          ]),
          if (asks.isNotEmpty) ...[
            label(ur ? 'میری خون کی درخواستیں' : 'My blood requests', [link(ur ? 'خون کی درخواست دیں' : 'Ask for blood', () => _openForm('blood'))]),
            sheet([
              for (final r in asks)
                entry(
                  icon: Icons.water_drop_outlined,
                  color: DisColors.danger,
                  lead: BloodBadge('${r['blood_group']}'),
                  title: '${r['title']}',
                  sub: dayTime('${r['needed_at']}', ur),
                  status: r['status'] == 'pending' && bloodEnded(r) ? StatusDot.of({...r, 'status': 'approved'}, ur) : StatusDot.of(r, ur),
                  reason: reasonOf(r),
                  actions: [
                    if (r['status'] == 'rejected' || (r['status'] == 'pending' && !bloodEnded(r)))
                      link(r['status'] == 'rejected' ? fix : edit, () => _openForm('blood', r))
                    else if (r['status'] != 'approved' || bloodEnded(r))
                      link(ur ? 'دوبارہ درخواست دیں' : 'Ask again', () => _openForm('blood', {...r, 'status': 'copy'}))
                    else ...[
                      link(ur ? 'خون مل گیا' : 'Blood found', () => _found(r)),
                      if (_lastNeed().difference(DateTime.parse('${r['needed_at']}Z')).inMinutes > 1) link(ur ? 'تاریخ بڑھائیں' : 'Extend', () => _extendBlood(r)),
                    ],
                    if ((r['status'] == 'pending' || r['status'] == 'approved') && !bloodEnded(r))
                      link(ur ? 'ہٹا دیں' : 'Take down', () => _takeDown(r), color: DisColors.danger),
                  ],
                ),
            ]),
          ],
          label(ur ? 'میرے کردار' : 'My roles'),
          sheet([
            entry(
              icon: Icons.storefront_outlined,
              color: disAccent(context),
              title: ur ? 'کاروبار کے مالک' : 'Business owner',
              sub: approved > 0
                  ? (ur ? 'منظور شدہ دکانیں: $approved' : 'Approved shops: $approved')
                  : (ur ? 'ہر دکان کے لیے ہماری منظوری ضروری ہے' : 'Each shop needs our approval'),
              status: approved > 0
                  ? StatusDot(DisColors.orb2, ur ? 'منظور شدہ' : 'Approved')
                  : (waiting ? StatusDot.of(const {'status': 'pending'}, ur) : null),
            ),
            entry(
              icon: Icons.water_drop_outlined,
              color: DisColors.danger,
              title: ur ? 'خون کا عطیہ دہندہ' : 'Blood donor',
              sub: donor == null
                  ? (ur ? 'ہماری ٹیم ہر عطیہ دہندہ کی جانچ کرتی ہے' : 'Our team checks every donor')
                  : [
                      ltr(donor['blood_group']),
                      if (donorLive)
                        ur ? 'پچھلے 30 دن میں ${donor['opens'] ?? 0} لوگوں نے آپ کا نمبر کھولا۔' : '${donor['opens'] ?? 0} people opened your number in the last 30 days.',
                    ].join(' · '),
              status: donor == null ? null : _donorDot(donor, ur),
              reason: donor == null ? null : reasonOf(donor),
              actions: [
                link(
                  donor == null ? (ur ? 'عطیہ دہندہ بنیں' : 'Become a donor') : (donor['status'] == 'rejected' ? fix : edit),
                  () => _openForm('donor'),
                ),
                if (donorLive && donor['state'] == 'away')
                  link(ur ? 'میں دوبارہ خون دے سکتا/سکتی ہوں' : 'I can give blood again', () => _canGive(true))
                else if (donorLive && donor['state'] != 'rest')
                  link(ur ? 'میں نے آج خون دیا' : 'I gave blood today', _gave),
                if (donorLive) link(ur ? 'کال کرنے والے کی شکایت' : 'Report a caller', _reportCaller),
                if (donor != null)
                  link(ur ? 'فہرست سے نام ہٹائیں' : 'Remove me from the list', _removeDonor, color: DisColors.danger),
              ],
            ),
            if (user['is_admin'] == true || user['rates_helper'] == true)
              entry(
                icon: Icons.storefront_outlined,
                color: disAccent(context),
                title: ur ? 'منڈی کے نرخ' : 'Mandi rates',
                sub: ur ? 'آپ نرخ تازہ رکھنے میں ہماری مدد کرتے ہیں' : 'You help us keep the prices fresh',
                actions: [
                  link(
                    ur ? 'نرخ درج کریں' : 'Enter rates',
                    () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => EnterRatesScreen(api: widget.api, isUr: ur))),
                  ),
                ],
              ),
            if (user['is_admin'] == true || user['listings_helper'] == true)
              entry(
                icon: Icons.fact_check_outlined,
                color: disAccent(context),
                title: ur ? 'چیک کرنے والے کاروبار' : 'Businesses to check',
                sub: ur ? 'کال کریں یا جائیں، اور جو وہ بتائیں لکھیں' : 'Call or visit, and write what they tell you',
                actions: [
                  link(
                    ur ? 'فہرست کھولیں' : 'Open the list',
                    () => Navigator.of(context).push(MaterialPageRoute(
                      builder: (_) => CheckScreen(api: widget.api, categories: widget.categories, isUr: ur, isAdmin: user['is_admin'] == true),
                    )),
                  ),
                ],
              ),
            entry(
              icon: Icons.work_outline_rounded,
              color: DisColors.blue,
              title: ur ? 'ملازم رکھنا' : 'Hiring',
              sub: ur ? 'ہماری ٹیم ہر ملازمت کی جانچ کرتی ہے' : 'Our team checks every job',
            ),
          ]),
          const SizedBox(height: 20),
          TextButton(
            onPressed: () => DisLauncher.privacyPolicy(ur),
            child: Text(ur ? 'رازداری کی پالیسی' : 'Privacy policy'),
          ),
          TextButton(
            style: TextButton.styleFrom(foregroundColor: DisColors.danger),
            onPressed: () => _deleteAccount(ur),
            child: Text(ur ? 'میرا اکاؤنٹ حذف کریں' : 'Delete my account'),
          ),
        ],
      ),
    );
  }

  String? _categoryIcon(Object? slug) {
    for (final c in widget.categories) {
      if (c['slug'] == slug) return c['icon']?.toString();
    }
    return slug?.toString();
  }

  Future<bool> _confirm(String question, String yes) async =>
      await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
          content: Text(question),
          actions: [
            TextButton(onPressed: () => Navigator.pop(c, false), child: Text(widget.isUr ? 'منسوخ کریں' : 'Cancel')),
            TextButton(
              style: TextButton.styleFrom(foregroundColor: DisColors.danger),
              onPressed: () => Navigator.pop(c, true),
              child: Text(yes),
            ),
          ],
        ),
      ) ??
      false;

  Future<void> _then(Future<void> Function() action, String done) async {
    try {
      await action();
      _snack(done);
    } catch (e) {
      _snack(e.toString());
    }
    if (mounted) await _loadProfile();
  }

  Future<void> _takeDown(Map<String, dynamic> p) async {
    final ur = widget.isUr;
    if (!await _confirm(ur ? '”${p['title']}“ ہٹا دیں؟' : 'Take down “${p['title']}”?', ur ? 'ہٹا دیں' : 'Take down')) return;
    await _then(() => widget.api.removePost('${p['page']}', p['id'] as int), ur ? 'ہٹا دیا گیا۔' : 'Removed.');
  }

  Future<void> _fill(Map<String, dynamic> p) async {
    final ur = widget.isUr;
    if (!await _confirm(ur ? 'بھرتی مکمل ہو گئی؟ یہ ملازمت پھر نظر نہیں آئے گی۔' : 'Is this job filled? It will no longer be shown.', ur ? 'جی ہاں' : 'Yes, filled')) return;
    await _then(() => widget.api.fillJob(p['id'] as int), ur ? 'بھرتی مکمل لکھ دی گئی۔' : 'Marked as filled.');
  }

  Future<void> _solve(Map<String, dynamic> p) async {
    final ur = widget.isUr;
    if (!await _confirm(ur ? 'مسئلہ حل ہو گیا؟ یہ اعلان پھر نظر نہیں آئے گا۔' : 'Is it solved? The notice will no longer be shown.', ur ? 'جی ہاں' : 'Yes, solved')) return;
    await _then(() => widget.api.solveNotice(p['id'] as int), ur ? 'مسئلہ حل لکھ دیا گیا۔' : 'Marked as solved.');
  }

  /// Where an approved donor stands, in the words of the website.
  StatusDot _donorDot(Map<String, dynamic> d, bool ur) => switch (d['state']) {
        'on' => StatusDot(DisColors.orb2, ur ? 'فہرست میں ہے' : 'On the list'),
        'away' => StatusDot(DisColors.slate400, ur ? 'دستیاب نہیں' : 'Not available'),
        'ask' => StatusDot(DisColors.amber, ur ? 'تصدیق باقی ہے' : 'Must confirm'),
        'hidden' => StatusDot(DisColors.slate400, ur ? 'ہماری ٹیم نے چھپایا' : 'Hidden by our team'),
        'rest' => StatusDot(DisColors.slate400, _backOn(d, ur)),
        _ => StatusDot.of(d, ur),
      };

  String _backOn(Map<String, dynamic> d, bool ur) {
    final day = dayName(isoDate(DateTime.parse('${d['last_donated']}T00:00:00Z').add(const Duration(days: donorRestDays))), ur);
    return ur ? 'حال ہی میں خون دیا، واپسی $day' : 'Gave recently, back on $day';
  }

  Future<void> _canGive(bool yes) => _then(
        () => widget.api.donorAction('confirm', {'yes': yes}),
        yes
            ? (widget.isUr ? 'شکریہ! آپ فہرست میں ہیں۔' : 'Thank you! You are on the list.')
            : (widget.isUr ? 'جب تک آپ دوبارہ ہاں نہ کہیں، آپ فہرست میں نہیں ہوں گے۔' : 'You are off the list until you say yes again.'),
      );

  Future<void> _gave() async {
    final ur = widget.isUr;
    if (!await _confirm(
      ur ? 'کیا آپ نے آج خون دیا؟ ہم آپ کا نام 12 ہفتے چھپا کر پھر دکھائیں گے۔' : 'Did you give blood today? We hide your name for 12 weeks, then show it again.',
      ur ? 'جی ہاں' : 'Yes, today',
    )) {
      return;
    }
    await _then(() => widget.api.donorAction('gave'), ur ? 'شکریہ! ہم آپ کا نام 12 ہفتے چھپا کر پھر دکھائیں گے۔' : 'Thank you! We hide your name for 12 weeks, then show it again.');
  }

  Future<void> _reportCaller() async {
    final ur = widget.isUr;
    ScaffoldMessenger.of(context).clearSnackBars();
    final sent = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => reportForm(ur: ur, caller: true, send: (v) => widget.api.donorAction('report_caller', v))),
    );
    if (sent == true) _snack(ur ? 'شکریہ۔ ہماری ٹیم دیکھے گی۔' : 'Thank you. Our team will look at it.');
  }

  Future<void> _found(Map<String, dynamic> r) async {
    final ur = widget.isUr;
    if (!await _confirm(ur ? 'خون مل گیا؟ درخواست بند ہو جائے گی۔' : 'Has blood been found? The request will be closed.', ur ? 'جی ہاں' : 'Yes, found')) return;
    await _then(() => widget.api.bloodAction('found', {'id': r['id']}), ur ? 'خوشی ہوئی۔ درخواست بند کر دی گئی۔' : 'Good to hear. The request is closed.');
  }

  /// The latest time a blood request can have.
  DateTime _lastNeed() => pakistanNow().add(const Duration(days: bloodMaxDays));

  Future<void> _extendBlood(Map<String, dynamic> r) async {
    final was = DateTime.parse('${r['needed_at']}');
    final last = _lastNeed();
    final at = await pickDateTime(
      context,
      start: was.add(const Duration(days: 1)),
      first: DateTime(was.year, was.month, was.day),
      last: DateTime(last.year, last.month, last.day),
    );
    if (at != null) {
      await _then(() => widget.api.bloodAction('extend', {'id': r['id'], 'needed_at': at}), widget.isUr ? 'وقت بدل دیا گیا۔' : 'The time is changed.');
    }
  }

  /// The latest last date the server accepts.
  DateTime _lastDate() {
    final now = DateTime.now();
    return DateTime(now.year, now.month, now.day + 60);
  }

  Future<void> _extend(Map<String, dynamic> p) async {
    final ur = widget.isUr;
    final now = DateTime.parse('${p['expires_at']}');
    final done = ur ? 'آخری تاریخ بدل دی گئی ہے۔' : 'The last date is changed.';
    if (p['page'] == 'notices' && noticeExtends(p) == 'ends_at') {
      final at = await pickDateTime(context, start: DateTime.parse('${p['ends_at']}').add(const Duration(hours: 1)), first: now, last: _lastDate());
      if (at != null) await _then(() => widget.api.extendNotice(p['id'] as int, 'ends_at', at), done);
      return;
    }
    final d = await showDatePicker(
      context: context,
      helpText: ur ? 'نئی آخری تاریخ' : 'New last date',
      firstDate: DateTime(now.year, now.month, now.day + 1),
      lastDate: _lastDate(),
      initialDate: _lastDate(),
    );
    if (d == null) return;
    await _then(() => p['page'] == 'jobs' ? widget.api.extendJob(p['id'] as int, isoDate(d)) : widget.api.extendNotice(p['id'] as int, 'expires_at', isoDate(d)), done);
  }

  Future<void> _removeDonor() async {
    final ur = widget.isUr;
    if (!await _confirm(
      ur ? 'عطیہ دہندگان کی فہرست سے اپنا نام ہٹائیں؟' : 'Remove yourself from the donor list?',
      ur ? 'ہٹا دیں' : 'Remove',
    )) {
      return;
    }
    await _then(widget.api.deleteDonor, ur ? 'اب آپ عطیہ دہندگان میں شامل نہیں۔' : 'You are no longer listed as a donor.');
  }

  /// Opens one form as its own page, then comes back here with fresh statuses.
  Future<void> _openForm(String kind, [Map<String, dynamic>? old]) async {
    final ur = widget.isUr;
    if (kind != 'details' && '${_user['phone'] ?? ''}'.isEmpty && !(kind == 'donor' && _donor != null) && old?['status'] != 'approved') {
      await _openForm('details'); // sending anything needs a phone number our team can call
      if (!mounted || _profile == null || '${_user['phone'] ?? ''}'.isEmpty) return;
    }
    var saved = <String, dynamic>{};
    if (kind == 'business' && old != null) {
      try {
        saved = await widget.api.businessForm(old['id'] as int);
      } catch (e) {
        return _snack('$e'); // without what is saved now, saving could wipe it
      }
      if (!mounted) return;
      old = {...old, ...?saved['item'] as Map?};
    }
    var bloodGroup = '';
    final form = switch (kind) {
      'details' => _detailsForm(ur),
      'donor' => _donorForm(ur),
      'blood' => bloodForm(api: widget.api, ur: ur, old: old, reason: _reason(old), onSent: (g) => bloodGroup = g),
      'claim' => _claimForm(ur, old!),
      'business' => old?['status'] == 'approved' ? _liveBusinessForm(ur, old!, saved) : _businessForm(ur, old, saved),
      'jobs' => jobForm(
          api: widget.api,
          ur: ur,
          shops: _list('listings').where((b) => b['status'] == 'approved').toList(),
          old: old,
          expiry: _expiry(old?['status'] == 'copy' ? null : old, 14),
          until: (f) => _until(ur, f),
          reason: _reason(old),
        ),
      _ => noticeForm(
          api: widget.api,
          ur: ur,
          old: old,
          expiry: _expiry(old?['status'] == 'copy' ? null : old, 7),
          until: (f) => _until(ur, f),
          reason: _reason(old),
        ),
    };
    ScaffoldMessenger.of(context).clearSnackBars(); // it would cover the form's send button
    final sent = await Navigator.of(context).push<bool>(MaterialPageRoute(builder: (_) => form));
    if (sent != true || !mounted) return;
    if (kind == 'blood') {
      openDonors(context, widget.api, ur, bloodGroup);
      _snack(ur
          ? 'بھیج دیا گیا۔ ہمارا انتظار نہ کریں: ان عطیہ دہندگان کو ابھی کال کریں اور ہسپتال کے بلڈ بینک سے بھی پوچھیں۔'
          : 'Sent. Do not wait for us: call these donors now and ask the hospital blood bank too.');
      return _loadProfile();
    }
    if (kind == 'donor') {
      await _loadProfile();
      return _snack(_donor?['status'] == 'approved'
          ? (ur ? 'شکریہ! آپ کی تفصیلات محفوظ ہو گئیں۔' : 'Thank you! Your donor details are saved.')
          : (ur ? 'شکریہ! ہماری ٹیم کی جانچ کے بعد آپ کا نام فہرست میں آ جائے گا۔' : 'Thank you! You will be listed after our team checks your details.'));
    }
    _snack(kind == 'details' || old?['status'] == 'approved'
        ? (ur ? 'محفوظ ہو گیا۔' : 'Saved.')
        : (ur ? 'شکریہ! ہماری ٹیم اسے دیکھے گی۔' : 'Thank you! Our team will check it.'));
    await _loadProfile();
  }

  Map<String, String> _initial(Map<String, dynamic>? old, List<String> keys) =>
      {for (final k in keys) k: '${old?[k] ?? ''}'};

  String? _reason(Map<String, dynamic>? old) => old?['status'] == 'rejected' ? old!['reject_reason']?.toString() : null;

  EntryForm _detailsForm(bool ur) {
    final u = _user;
    return EntryForm(
      title: ur ? 'آپ کی تفصیلات' : 'Your details',
      sendLabel: ur ? 'محفوظ کریں' : 'Save',
      isUr: ur,
      initial: {..._initial(u, ['name', 'area', 'phone']), 'uses': (u['uses'] as List? ?? []).join(',')},
      parts: (f) => [
        FormPart(
          ur ? 'آپ کے بارے میں' : 'About you',
          help: ur
              ? 'فون نمبر صرف ہماری ٹیم دیکھتی ہے۔ یہ ایپ یا ویب سائٹ پر نہیں دکھایا جاتا۔'
              : 'Only our team sees your phone number. It is not shown in the app or on the site.',
          children: [
            f.text('name', ur ? 'پورا نام' : 'Full name', max: 100),
            f.text('area', ur ? 'علاقہ / محلہ' : 'Area / Mohalla', max: 100),
            f.phone('phone'),
          ],
        ),
        FormPart(
          ur ? 'آپ یہاں کیا کرتے ہیں' : 'What you do here',
          help: ur
              ? 'آپ اسے کسی بھی وقت بدل سکتے ہیں۔ دکان یا عطیہ دہندہ کے اندراج کے لیے ہماری منظوری پھر بھی ضروری ہے۔'
              : 'You can change this any time. A shop or donor entry still needs our approval.',
          children: [f.uses()],
        ),
      ],
      send: widget.api.updateProfile,
    );
  }

  FormPart _hoursPart(bool ur, EntryFormState f) => FormPart(
        ur ? 'اوقاتِ کار' : 'Opening hours',
        help: ur ? 'جو دن آپ نہ لکھیں وہ بند دکھائے جاتے ہیں۔' : 'Days you leave out are shown as closed.',
        children: [f.hours()],
      );

  String _descriptionHint(bool ur) =>
      ur ? 'ڈاکٹر کے لیے شعبہ لکھیں: دل، جلد، بچے…' : 'For a doctor, write the specialty: heart, skin, child…';

  DetailsFields _details(bool ur, EntryFormState f, String category, [Map<String, dynamic>? saved]) =>
      DetailsFields(form: f, api: widget.api, category: category, isUr: ur, fields: saved?['fields'] as List?);

  EntryForm _businessForm(bool ur, Map<String, dynamic>? old, Map<String, dynamic> saved) => EntryForm(
        title: old == null ? (ur ? 'اپنا کاروبار شامل کریں' : 'Add your business') : '${old['name']}',
        sendLabel: ur ? 'جائزے کے لیے بھیجیں' : 'Send for review',
        isUr: ur,
        reason: _reason(old),
        initial: {
          ..._initial(old, ['name', 'category', 'area', 'phone', 'address', 'hours', 'description', 'lat', 'lng']),
          if (old != null) ...detailsInitial(saved, '${old['category']}'),
        },
        parts: (f) => [
          FormPart(
            ur ? 'کاروبار' : 'The business',
            help: ur ? 'ڈائریکٹری میں لوگ سب سے پہلے یہی دیکھتے ہیں۔' : 'What people see first in the directory.',
            children: [
              f.text('name', ur ? 'کاروبار کا نام' : 'Business name', max: 200),
              f.pick('category', ur ? 'زمرہ' : 'Category', {
                for (final c in widget.categories)
                  '${c['slug']}': ur && '${c['name_ur'] ?? ''}'.isNotEmpty ? '${c['name_ur']}' : '${c['name_en']}',
              }),
              f.text('area', ur ? 'علاقہ / محلہ' : 'Area / Mohalla', max: 100),
              f.text('description', ur ? 'مختصر تفصیل (اختیاری)' : 'Short description (optional)',
                  min: 0, max: 2000, lines: 3, hint: _descriptionHint(ur)),
            ],
          ),
          if (f.value('category').isNotEmpty) _details(ur, f, f.value('category'), old == null ? null : saved),
          FormPart(
            ur ? 'رابطہ اور جگہ' : 'Contact and place',
            help: ur
                ? 'گاہک اسی نمبر پر کال کرتے اور اسی پتے پر آتے ہیں۔'
                : 'Customers call this number and follow these directions.',
            children: [
              f.phone('phone'),
              f.text('address', ur ? 'پتہ (اختیاری)' : 'Address (optional)', min: 0, max: 255),
              f.location(),
            ],
          ),
          _hoursPart(ur, f),
          FormPart(
            ur ? 'ثبوت' : 'Proof',
            help: old == null
                ? (ur
                    ? 'اپنی دکان کے سامنے کی تصویر شامل کریں، بورڈ صاف پڑھا جائے۔ یہ صرف ہماری ٹیم دیکھتی ہے۔'
                    : 'Add a photo of your shop front with a readable signboard. Only our team sees it.')
                : (ur ? 'نئی تصویر شامل کریں، یا پہلے والی رہنے دیں۔' : 'Add a new photo, or keep the one you sent.'),
            children: [f.photo()],
          ),
        ],
        send: (v) {
          final photo = v.remove('photo');
          if (old == null && (photo ?? '').isEmpty) {
            throw ApiException(ur ? 'دکان کی تصویر شامل کریں۔' : 'Please add a photo of your shop.', 422);
          }
          return widget.api.sendBusiness(withDetails(withoutSameHours(v, old)), id: old?['id'] as int?, photoPath: photo);
        },
      );

  EntryForm _liveBusinessForm(bool ur, Map<String, dynamic> old, Map<String, dynamic> saved) => EntryForm(
        title: '${old['name']}',
        sendLabel: ur ? 'تبدیلیاں محفوظ کریں' : 'Save changes',
        isUr: ur,
        initial: {..._initial(old, ['phone', 'address', 'hours', 'description']), ...detailsInitial(saved, '${old['category']}')},
        parts: (f) => [
          _details(ur, f, '${old['category']}', saved),
          FormPart(
            ur ? 'رابطہ اور جگہ' : 'Contact and place',
            help: ur
                ? 'گاہک اسی نمبر پر کال کرتے اور اسی پتے پر آتے ہیں۔'
                : 'Customers call this number and follow these directions.',
            children: [f.phone('phone'), f.text('address', ur ? 'پتہ (اختیاری)' : 'Address (optional)', min: 0, max: 255)],
          ),
          _hoursPart(ur, f),
          FormPart(
            ur ? 'تفصیل' : 'Description',
            help: ur ? 'نام یا زمرہ بدلنے کے لیے ہماری ٹیم سے کہیں۔' : 'To change the name or category, please ask our team.',
            children: [
              f.text('description', ur ? 'تفصیل (اختیاری)' : 'Description (optional)',
                  min: 0, max: 2000, lines: 4, hint: _descriptionHint(ur)),
            ],
          ),
        ],
        send: (v) => widget.api.updateBusiness(old['id'] as int, withDetails(withoutSameHours(v, old), '${old['category']}')),
      );

  EntryForm _claimForm(bool ur, Map<String, dynamic> old) => EntryForm(
        title: '${old['business_name']}',
        sendLabel: ur ? 'جائزے کے لیے بھیجیں' : 'Send for review',
        isUr: ur,
        reason: _reason(old),
        parts: (f) => [
          FormPart(
            ur ? 'ملکیت کا دعویٰ' : 'Claim this business',
            help: ur
                ? 'لکھیں کہ یہ کاروبار آپ کا ہے، مثلاً کب سے چلا رہے ہیں۔'
                : 'Tell us how it is yours, for example since when you run it.',
            children: [f.text('note', ur ? 'آپ کا پیغام' : 'Your note', max: 1000, lines: 4)],
          ),
        ],
        send: (v) => widget.api.claimBusiness(old['business_id'] as int, v['note']!),
      );

  EntryForm _donorForm(bool ur) {
    final d = _donor;
    final u = _user;
    final ticks = d?['agreed_at'] == null; // asked once
    return EntryForm(
      title: d == null ? (ur ? 'عطیہ دہندہ بنیں' : 'Become a donor') : (ur ? 'آپ کی تفصیلات' : 'Your donor details'),
      sendLabel: ur ? 'محفوظ کریں' : 'Save',
      isUr: ur,
      reason: _reason(d),
      initial: {
        'blood_group': '${d?['blood_group'] ?? ''}',
        'area': '${d?['area'] ?? u['area'] ?? ''}',
        'phone': '${d?['phone'] ?? u['phone'] ?? ''}',
        'whatsapp': '${d?['whatsapp'] ?? ''}',
        'best_time': '${d?['best_time'] ?? 'any'}',
        'last_donated': '${d?['last_donated'] ?? ''}',
        'available': d == null || '${d['available']}' == '1' ? '1' : '0',
      },
      parts: (f) => [
        FormPart(
          ur ? 'آپ کا خون' : 'Your blood',
          help: ur
              ? 'ہماری ٹیم ہر عطیہ دہندہ کی جانچ کرتی ہے۔ نیا بلڈ گروپ، فون یا واٹس ایپ نمبر دوبارہ چیک ہوتا ہے۔'
              : 'Our team checks every donor. A new blood group, phone or WhatsApp number is checked again.',
          children: [
            f.pick('blood_group', ur ? 'بلڈ گروپ' : 'Blood group', {
              for (final g in const ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']) g: ltr(g),
            }),
            f.date('last_donated', ur ? 'آخری عطیہ (اختیاری)' : 'Last donation (optional)',
                first: DateTime(2000), last: DateTime.now(), optional: true),
            f.toggle('available', ur ? 'میں ابھی عطیہ دینے کے لیے دستیاب ہوں' : 'I am available to donate now'),
          ],
        ),
        if (ticks)
          FormPart(
            ur ? 'کیا آپ خون دے سکتے ہیں؟' : 'Can you give blood?',
            help: ur ? 'ہم صرف یہی ایک سوال پوچھتے ہیں۔ صحت کی جانچ ہسپتال کرتا ہے۔' : 'We ask only this one question. The hospital checks your health.',
            children: [
              f.mustTick('healthy', ur ? 'میری عمر 18 سے 60 سال، وزن 50 کلو یا زیادہ، اور صحت اچھی ہے' : 'I am 18 to 60 years old, weigh 50 kg or more, and am in good health'),
            ],
          ),
        FormPart(
          ur ? 'آپ سے رابطہ' : 'How to reach you',
          help: ur ? 'صرف لاگ ان لوگ آپ کا نمبر کھول سکتے ہیں، ایک وقت میں ایک عطیہ دہندہ۔' : 'Only logged-in people can open your number, one donor at a time.',
          children: [
            f.phone('phone'),
            f.text('whatsapp', ur ? 'واٹس ایپ (اختیاری)' : 'WhatsApp (optional)', min: 0, max: 20, hint: '0300-1234567', keyboard: TextInputType.phone),
            f.pick('best_time', ur ? 'کال کا بہترین وقت' : 'Best time to call', donorTimes(ur)),
            f.text('area', ur ? 'علاقہ / محلہ' : 'Area / Mohalla', max: 100),
            if (ticks)
              f.mustTick('agree', ur ? 'مجھے منظور ہے کہ میرا نام، بلڈ گروپ اور علاقہ سب کو نظر آئے' : 'I agree that my name, blood group and area are shown to everyone'),
          ],
        ),
      ],
      send: (v) async {
        await widget.api.donorAction('save', {...v, 'available': v['available'] == '1' ? 1 : 0});
      },
    );
  }

  Widget _until(bool ur, EntryFormState f) {
    final now = DateTime.now();
    return f.date('expires_at', ur ? 'کب تک دکھائیں' : 'Show until', first: now, last: DateTime(now.year, now.month, now.day + 60));
  }

  /// The date is asked again when the old one has passed.
  String _expiry(Map<String, dynamic>? old, int days) => old != null && !StatusDot.expired(old)
      ? '${old['expires_at']}'
      : isoDate(DateTime.now().add(Duration(days: days)));
}

/// Explains what is removed and returns the typed password, or null when cancelled.
class _DeleteAccountDialog extends StatefulWidget {
  final bool isUr;
  const _DeleteAccountDialog({required this.isUr});

  @override
  State<_DeleteAccountDialog> createState() => _DeleteAccountDialogState();
}

class _DeleteAccountDialogState extends State<_DeleteAccountDialog> {
  final _pass = TextEditingController();

  @override
  void dispose() {
    _pass.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    return AlertDialog(
      scrollable: true,
      title: Text(ur ? 'اکاؤنٹ حذف کریں؟' : 'Delete account?'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            ur
                ? 'آپ کی تفصیلات، عطیہ دہندہ کا اندراج، خون کی درخواستیں، ملازمتیں، اعلانات اور آپ کے شامل کیے ہوئے کاروبار ہمیشہ کے لیے حذف ہو جائیں گے۔'
                : 'Your details, donor entry, blood requests, jobs, notices and the businesses you added will be deleted for good.',
          ),
          const SizedBox(height: 14),
          TextField(
            controller: _pass,
            obscureText: true,
            decoration: InputDecoration(labelText: ur ? 'پاس ورڈ' : 'Password'),
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: Text(ur ? 'منسوخ کریں' : 'Cancel'),
        ),
        TextButton(
          style: TextButton.styleFrom(foregroundColor: DisColors.danger),
          onPressed: () {
            if (_pass.text.isNotEmpty) Navigator.pop(context, _pass.text);
          },
          child: Text(ur ? 'حذف کریں' : 'Delete'),
        ),
      ],
    );
  }
}
