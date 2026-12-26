import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../services/api_client.dart';
import '../services/offline_cache.dart';
import '../theme/dis_theme.dart';
import '../widgets/business_card.dart';
import '../widgets/entry_form.dart';

class CommunityScreen extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final int initialSubTab;
  final VoidCallback? onOpenAccount;

  /// Opens a form on My account: 'donor', 'jobs' or 'notices'.
  final void Function(String form)? onPost;

  const CommunityScreen({
    super.key,
    required this.api,
    required this.isUr,
    this.initialSubTab = 0,
    this.onOpenAccount,
    this.onPost,
  });

  @override
  State<CommunityScreen> createState() => _CommunityScreenState();
}

class _CommunityScreenState extends State<CommunityScreen> {
  late int _index;

  @override
  void initState() {
    super.initState();
    _index = widget.initialSubTab.clamp(0, 3);
  }

  @override
  void didUpdateWidget(covariant CommunityScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.initialSubTab != oldWidget.initialSubTab) {
      setState(() => _index = widget.initialSubTab.clamp(0, 3));
    }
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final labels = ur
        ? ['منڈی', 'خون', 'ملازمت', 'اعلانات']
        : ['Mandi', 'Donors', 'Jobs', 'Notices'];

    return Container(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomRight,
          colors: isDark
              ? const [Color(0xFF0A111F), Color(0xFF0C1828), Color(0xFF0A2428)]
              : const [Color(0xFFF4F7FA), Color(0xFFEEF3F7), Color(0xFFEDF7F5)],
        ),
      ),
      child: Column(
        children: [
          // Frosted-Glass Pill Segmented Switcher (Light & Dark aware)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
            child: Container(
              padding: const EdgeInsets.all(4),
              decoration: BoxDecoration(
                color: isDark
                    ? Colors.white.withValues(alpha: 0.06)
                    : const Color(0xFFE6ECF2),
                borderRadius: BorderRadius.circular(24),
                border: Border.all(
                  color: isDark
                      ? Colors.white.withValues(alpha: 0.12)
                      : Colors.white.withValues(alpha: 0.8),
                ),
              ),
              child: Row(
                children: List.generate(labels.length, (i) {
                  final active = _index == i;
                  return Expanded(
                    child: GestureDetector(
                      onTap: () {
                        if (_index == i) return;
                        HapticFeedback.selectionClick();
                        setState(() => _index = i);
                      },
                      child: AnimatedContainer(
                        duration: const Duration(milliseconds: 200),
                        curve: Curves.easeOutCubic,
                        padding: const EdgeInsets.symmetric(vertical: 9),
                        decoration: BoxDecoration(
                          color: active && !isDark ? Colors.white : null,
                          gradient: active && isDark
                              ? LinearGradient(
                                  colors: [
                                    const Color(0xFF34D399).withValues(alpha: 0.25),
                                    const Color(0xFF38BDF8).withValues(alpha: 0.22),
                                  ],
                                )
                              : null,
                          borderRadius: BorderRadius.circular(20),
                          border: active && isDark
                              ? Border.all(
                                  color: const Color(0xFF34D399).withValues(alpha: 0.45),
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
                          labels[i],
                          style: TextStyle(
                            fontSize: 13,
                            fontWeight: active ? FontWeight.w800 : FontWeight.w600,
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
                }),
              ),
            ),
          ),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.only(bottom: 78),
              child: IndexedStack(
                index: _index,
                children: [
                  _MandiTab(api: widget.api, isUr: ur),
                  _DonorsTab(
                    api: widget.api,
                    isUr: ur,
                    onOpenAccount: widget.onOpenAccount,
                    onPost: () => widget.onPost?.call('donor'),
                  ),
                  _JobsTab(
                    api: widget.api,
                    isUr: ur,
                    onPost: () => widget.onPost?.call('jobs'),
                  ),
                  _NoticesTab(
                    api: widget.api,
                    isUr: ur,
                    onPost: () => widget.onPost?.call('notices'),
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

/// The one way from a public list to its form.
Widget _postButton(BuildContext context, String label, VoidCallback onTap) => Align(
      alignment: AlignmentDirectional.centerEnd,
      child: FilledButton.icon(
        style: disPrimaryButton(context),
        onPressed: onTap,
        icon: const Icon(Icons.add_rounded, size: 18),
        label: Text(label),
      ),
    );

/// List with the post button as its first row.
Widget _postList({required Future<void> Function() onRefresh, required Widget button, required int count, required Widget Function(int i) item}) =>
    RefreshIndicator(
      onRefresh: onRefresh,
      child: ListView.separated(
        padding: const EdgeInsets.fromLTRB(16, 2, 16, 24),
        itemCount: count + 1,
        separatorBuilder: (_, __) => const SizedBox(height: 10),
        itemBuilder: (_, i) => i == 0 ? button : item(i - 1),
      ),
    );

Widget _tile(IconData icon, Color color) => Container(
      width: 44,
      height: 44,
      decoration: BoxDecoration(color: color.withValues(alpha: 0.13), borderRadius: BorderRadius.circular(12)),
      child: Icon(icon, size: 22, color: color),
    );

Widget _emptyState(
  BuildContext context, {
  required IconData icon,
  required Color accent,
  required String title,
  required String subtitle,
  String? actionLabel,
  VoidCallback? onAction,
}) {
  final theme = Theme.of(context);
  final isDark = theme.brightness == Brightness.dark;
  return Center(
    child: Padding(
      padding: const EdgeInsets.all(32),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 64,
            height: 64,
            decoration: BoxDecoration(
              color: isDark ? accent.withValues(alpha: 0.16) : accent.withValues(alpha: 0.1),
              shape: BoxShape.circle,
            ),
            child: Icon(icon, size: 30, color: accent),
          ),
          const SizedBox(height: 16),
          Text(
            title,
            textAlign: TextAlign.center,
            style: theme.textTheme.titleMedium?.copyWith(
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            subtitle,
            textAlign: TextAlign.center,
            style: theme.textTheme.bodySmall?.copyWith(
              color: theme.colorScheme.onSurfaceVariant,
              height: 1.4,
            ),
          ),
          if (actionLabel != null && onAction != null) ...[
            const SizedBox(height: 18),
            FilledButton.tonal(
              onPressed: onAction,
              child: Text(actionLabel),
            ),
          ],
        ],
      ),
    ),
  );
}

class _MandiTab extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  const _MandiTab({required this.api, required this.isUr});

  @override
  State<_MandiTab> createState() => _MandiTabState();
}

class _MandiTabState extends State<_MandiTab> {
  bool _loading = true;
  bool _offline = false;
  String? _date;
  List<Map<String, dynamic>> _items = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _offline = false;
    });
    try {
      final res = await widget.api.mandi();
      await OfflineCache.save('mandi', res);
      if (!mounted) return;
      _apply(res, false);
    } catch (_) {
      final cached = await OfflineCache.load('mandi');
      if (!mounted) return;
      if (cached != null) {
        _apply(cached.data, true);
      } else {
        setState(() => _loading = false);
      }
    }
  }

  void _apply(Map<String, dynamic> data, bool offline) {
    setState(() {
      _date = data['date']?.toString();
      _items = (data['items'] as List? ?? [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
      _offline = offline;
      _loading = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_items.isEmpty) {
      return _emptyState(
        context,
        icon: Icons.store_mall_directory_rounded,
        accent: DisColors.brand,
        title: ur ? 'آج کے منڈی ریٹ ابھی اپڈیٹ نہیں ہوئے' : 'No mandi rates posted yet',
        subtitle: ur
            ? 'روزانہ سبزی اور اشیائے ضروریہ کے سرکاری ریٹ یہاں دکھائے جاتے ہیں۔'
            : 'Daily D.I. Khan market prices appear here as soon as they are updated.',
      );
    }
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 24),
        children: [
          Row(
            children: [
              Text(
                ur ? 'تاریخ: ${_date ?? ""}' : 'Updated ${_date ?? ""}',
                style: theme.textTheme.bodySmall?.copyWith(
                  fontWeight: FontWeight.w700,
                  color: theme.colorScheme.onSurfaceVariant,
                ),
              ),
              if (_offline) ...[
                const SizedBox(width: 8),
                Text(
                  ur ? '• آف لائن' : '• Offline',
                  style: const TextStyle(fontSize: 12, color: DisColors.amber, fontWeight: FontWeight.w600),
                ),
              ],
              const Spacer(),
              Text(
                '${_items.length} ${ur ? "اشیاء" : "items"}',
                style: theme.textTheme.bodySmall?.copyWith(
                  color: theme.colorScheme.onSurfaceVariant,
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Card(
            child: ListView.separated(
              shrinkWrap: true,
              physics: const NeverScrollableScrollPhysics(),
              itemCount: _items.length,
              separatorBuilder: (_, __) => const Divider(height: 1, indent: 16, endIndent: 16),
              itemBuilder: (_, i) {
                final it = _items[i];
                final name = ur ? (it['name_ur']?.toString() ?? '') : (it['name_en']?.toString() ?? '');
                final unit = ur ? (it['unit_ur']?.toString() ?? '') : (it['unit_en']?.toString() ?? '');
                final range = it['range']?.toString() ?? '—';
                return Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              name,
                              style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                            ),
                            Text(
                              unit,
                              style: theme.textTheme.bodySmall?.copyWith(
                                color: theme.colorScheme.onSurfaceVariant,
                              ),
                            ),
                          ],
                        ),
                      ),
                      Text(
                        'Rs. $range',
                        style: TextStyle(
                          fontWeight: FontWeight.w800,
                          fontSize: 15.5,
                          color: isDark ? DisColors.orb3 : DisColors.brandDark,
                        ),
                      ),
                    ],
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }
}

class _DonorsTab extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final VoidCallback? onOpenAccount;
  final VoidCallback onPost;
  const _DonorsTab({required this.api, required this.isUr, this.onOpenAccount, required this.onPost});

  @override
  State<_DonorsTab> createState() => _DonorsTabState();
}

class _DonorsTabState extends State<_DonorsTab> {
  static const _groups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
  String? _group;
  bool _loading = true;
  List<Map<String, dynamic>> _items = [];

  // Members' lists hold phone numbers; a guest on the same phone must not get them from the cache.
  String get _cacheKey => 'donors_${widget.api.isLoggedIn ? "member" : "guest"}_${_group ?? "all"}';

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await widget.api.donors(bloodGroup: _group);
      await OfflineCache.save(_cacheKey, res);
      if (!mounted) return;
      setState(() {
        _items = (res['items'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _loading = false;
      });
    } catch (_) {
      final cached = await OfflineCache.load(_cacheKey);
      if (!mounted) return;
      setState(() {
        _items = (cached?.data['items'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return Column(
      children: [
        SizedBox(
          height: 40,
          child: ListView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            children: [
              _groupPill(context, ur ? 'سب' : 'All', _group == null, () {
                setState(() => _group = null);
                _load();
              }),
              ..._groups.map(
                (g) => _groupPill(context, g, _group == g, () {
                  setState(() => _group = g);
                  _load();
                }),
              ),
            ],
          ),
        ),
        const SizedBox(height: 10),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _items.isEmpty
                  ? _emptyState(
                      context,
                      icon: Icons.water_drop_rounded,
                      accent: DisColors.danger,
                      title: ur ? 'کوئی عطیہ دہندہ دستیاب نہیں' : 'No matching donors right now',
                      subtitle: ur
                          ? 'اگر آپ خون عطیہ کرنا چاہتے ہیں تو اپنے اکاؤنٹ سے رجسٹر کریں۔'
                          : 'Help save lives in D.I. Khan by registering as a volunteer blood donor.',
                      actionLabel: ur ? 'عطیہ دہندہ بنیں' : 'Become a donor',
                      onAction: widget.onPost,
                    )
                  : _postList(
                      onRefresh: _load,
                      button: _postButton(context, ur ? 'عطیہ دہندہ بنیں' : 'Become a donor', widget.onPost),
                      count: _items.length,
                      item: (i) {
                          final d = _items[i];
                          final phone = d['phone']?.toString() ?? '';
                          return Card(
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Row(
                                children: [
                                  Container(
                                    width: 44,
                                    height: 44,
                                    decoration: BoxDecoration(
                                      color: isDark
                                          ? DisColors.danger.withValues(alpha: 0.18)
                                          : DisColors.dangerSoft,
                                      borderRadius: BorderRadius.circular(13),
                                    ),
                                    alignment: Alignment.center,
                                    child: Text(
                                      d['blood_group']?.toString() ?? '',
                                      style: const TextStyle(
                                        color: DisColors.danger,
                                        fontWeight: FontWeight.w800,
                                        fontSize: 14,
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          d['name']?.toString() ?? '',
                                          style: const TextStyle(
                                            fontWeight: FontWeight.w700,
                                            fontSize: 15,
                                          ),
                                        ),
                                        const SizedBox(height: 2),
                                        Text(
                                          [
                                            d['area']?.toString() ?? '',
                                            if (d['last_donated'] != null)
                                              '${ur ? "آخری عطیہ" : "Last"}: ${d['last_donated']}',
                                          ].where((s) => s.isNotEmpty).join(' • '),
                                          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                                                color: Theme.of(context).colorScheme.onSurfaceVariant,
                                              ),
                                        ),
                                      ],
                                    ),
                                  ),
                                  if (phone.isNotEmpty)
                                    FilledButton.tonalIcon(
                                      style: FilledButton.styleFrom(
                                        backgroundColor: isDark
                                            ? DisColors.danger.withValues(alpha: 0.18)
                                            : DisColors.dangerSoft,
                                        foregroundColor: DisColors.danger,
                                        visualDensity: VisualDensity.compact,
                                      ),
                                      onPressed: () => DisLauncher.call(phone),
                                      icon: const Icon(Icons.call_rounded, size: 16),
                                      label: Text(ur ? 'کال' : 'Call'),
                                    )
                                  else if (!widget.api.isLoggedIn)
                                    TextButton(
                                      onPressed: widget.onOpenAccount,
                                      child: Text(ur ? 'کال کے لیے لاگ ان کریں' : 'Log in to call'),
                                    ),
                                ],
                              ),
                            ),
                          );
                        },
                    ),
        ),
      ],
    );
  }

  Widget _groupPill(
    BuildContext context,
    String label,
    bool selected,
    VoidCallback onTap,
  ) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return Padding(
      padding: const EdgeInsetsDirectional.only(end: 8),
      child: Material(
        color: selected
            ? DisColors.danger
            : (isDark ? DisColors.darkSurface : DisColors.surface),
        borderRadius: BorderRadius.circular(11),
        child: InkWell(
          borderRadius: BorderRadius.circular(11),
          onTap: onTap,
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 14),
            alignment: Alignment.center,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(11),
              border: selected
                  ? null
                  : Border.all(
                      color: isDark ? DisColors.darkLine : const Color(0xFFE5E7EB),
                    ),
            ),
            child: Text(
              label,
              style: TextStyle(
                color: selected
                    ? Colors.white
                    : (isDark ? Colors.white70 : DisColors.slate700),
                fontWeight: FontWeight.w700,
                fontSize: 13,
              ),
            ),
          ),
        ),
      ),
    );
  }
}

class _JobsTab extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final VoidCallback onPost;
  const _JobsTab({required this.api, required this.isUr, required this.onPost});

  @override
  State<_JobsTab> createState() => _JobsTabState();
}

class _JobsTabState extends State<_JobsTab> {
  bool _loading = true;
  List<Map<String, dynamic>> _items = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await widget.api.jobs();
      await OfflineCache.save('jobs', res);
      if (!mounted) return;
      setState(() {
        _items = (res['items'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _loading = false;
      });
    } catch (_) {
      final cached = await OfflineCache.load('jobs');
      if (!mounted) return;
      setState(() {
        _items = (cached?.data['items'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_items.isEmpty) {
      return _emptyState(
        context,
        icon: Icons.work_outline_rounded,
        accent: DisColors.blue,
        title: ur ? 'ابھی کوئی ملازمت پوسٹ نہیں ہوئی' : 'No active jobs right now',
        subtitle: ur
            ? 'اگر آپ کو عملے کی ضرورت ہے تو اپنے اکاؤنٹ سے مفت ملازمت پوسٹ کریں۔'
            : 'Hiring in D.I. Khan? Post a local job opening for free from your account.',
        actionLabel: ur ? 'ملازمت کا اشتہار دیں' : 'Post a job',
        onAction: widget.onPost,
      );
    }
    return _postList(
      onRefresh: _load,
      button: _postButton(context, ur ? 'ملازمت کا اشتہار دیں' : 'Post a job', widget.onPost),
      count: _items.length,
      item: (i) {
          final j = _items[i];
          final contact = j['contact']?.toString() ?? '';
          final hasDigits = RegExp(r'\d{7,}').hasMatch(contact);
          return Card(
            child: Padding(
              padding: const EdgeInsets.all(15),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _tile(Icons.work_outline_rounded, DisColors.blue),
                  const SizedBox(width: 12),
                  Expanded(child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (j['sponsored'] == true) ...[
                    SponsoredTag(isUr: ur),
                    const SizedBox(height: 6),
                  ],
                  Text(
                    j['title']?.toString() ?? '',
                    style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                  ),
                  const SizedBox(height: 3),
                  Text(
                    '${j['employer'] ?? ''} • ${j['area'] ?? ''}',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    j['description']?.toString() ?? '',
                  ),
                  const SizedBox(height: 12),
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          '$contact\n${ur ? "آخری تاریخ" : "Open until"} ${ltr(j['expires_at'])}',
                          style: theme.textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w600, height: 1.5),
                        ),
                      ),
                      if (hasDigits)
                        FilledButton.tonalIcon(
                          onPressed: () => DisLauncher.call(contact),
                          icon: const Icon(Icons.call_rounded, size: 16),
                          label: Text(ur ? 'رابطہ' : 'Call'),
                          style: FilledButton.styleFrom(visualDensity: VisualDensity.compact),
                        ),
                    ],
                  ),
                ],
              )),
                ],
              ),
            ),
          );
        },
    );
  }
}

class _NoticesTab extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final VoidCallback onPost;
  const _NoticesTab({required this.api, required this.isUr, required this.onPost});

  @override
  State<_NoticesTab> createState() => _NoticesTabState();
}

class _NoticesTabState extends State<_NoticesTab> {
  bool _loading = true;
  List<Map<String, dynamic>> _items = [];

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final res = await widget.api.notices();
      await OfflineCache.save('notices', res);
      if (!mounted) return;
      setState(() {
        _items = (res['items'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _loading = false;
      });
    } catch (_) {
      final cached = await OfflineCache.load('notices');
      if (!mounted) return;
      setState(() {
        _items = (cached?.data['items'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    if (_loading) return const Center(child: CircularProgressIndicator());
    if (_items.isEmpty) {
      return _emptyState(
        context,
        icon: Icons.campaign_outlined,
        accent: DisColors.amber,
        title: ur ? 'کوئی اعلان موجود نہیں' : 'No active notices',
        subtitle: ur
            ? 'شہر کے اہم اعلانات، اجتماعات یا عوامی پیغامات یہاں شائع ہوتے ہیں۔'
            : 'Share a community announcement, event, or public notice for D.I. Khan.',
        actionLabel: ur ? 'اعلان کریں' : 'Post a notice',
        onAction: widget.onPost,
      );
    }
    return _postList(
      onRefresh: _load,
      button: _postButton(context, ur ? 'اعلان کریں' : 'Post a notice', widget.onPost),
      count: _items.length,
      item: (i) {
          final n = _items[i];
          return Card(
            child: Padding(
              padding: const EdgeInsets.all(15),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _tile(Icons.campaign_outlined, DisColors.amber),
                  const SizedBox(width: 12),
                  Expanded(child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (n['sponsored'] == true) ...[
                    SponsoredTag(isUr: ur),
                    const SizedBox(height: 6),
                  ],
                  Text(
                    n['title']?.toString() ?? '',
                    style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                  ),
                  const SizedBox(height: 6),
                  Text(n['body']?.toString() ?? ''),
                  const SizedBox(height: 10),
                  Text(
                    [
                      if (n['poster'] != null) n['poster'].toString(),
                      if (n['expires_at'] != null)
                        '${ur ? "آخری تاریخ" : "Until"} ${ltr(n['expires_at'])}',
                    ].join(' • '),
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                  ),
                ],
              )),
                ],
              ),
            ),
          );
        },
    );
  }
}
