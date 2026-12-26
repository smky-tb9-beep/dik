import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../services/api_client.dart';
import '../services/offline_cache.dart';
import '../theme/dis_theme.dart';
import 'donors_screen.dart';
import 'jobs_screen.dart';
import 'notices_screen.dart';

class CommunityScreen extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final int initialSubTab;
  final VoidCallback? onOpenAccount;

  /// Tells which part is open now, so that [initialSubTab] stays true.
  final ValueChanged<int>? onSubTab;

  /// Opens a form on My account: 'blood', 'donor', 'jobs' or 'notices'.
  final void Function(String form)? onPost;

  const CommunityScreen({
    super.key,
    required this.api,
    required this.isUr,
    this.initialSubTab = 0,
    this.onOpenAccount,
    this.onSubTab,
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
    if (widget.initialSubTab != _index) {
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
                        widget.onSubTab?.call(i);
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
                  DonorsTab(
                    api: widget.api,
                    isUr: ur,
                    onOpenAccount: widget.onOpenAccount,
                    onPost: (form) => widget.onPost?.call(form),
                  ),
                  JobsTab(
                    api: widget.api,
                    isUr: ur,
                    onPost: () => widget.onPost?.call('jobs'),
                  ),
                  NoticesTab(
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
