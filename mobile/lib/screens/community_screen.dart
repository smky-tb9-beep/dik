import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';
import 'donors_screen.dart';
import 'jobs_screen.dart';
import 'notices_screen.dart';
import 'rates_screen.dart';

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
                  RatesTab(api: widget.api, isUr: ur),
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
