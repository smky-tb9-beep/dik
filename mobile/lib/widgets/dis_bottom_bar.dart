import 'package:flutter/material.dart';
import '../theme/dis_theme.dart';

/// Floating frosted-glass bottom dock with glowing top indicator bar and AI badge.
class DisBottomBar extends StatelessWidget {
  final int currentIndex;
  final bool isUr;
  final ValueChanged<int> onTap;

  const DisBottomBar({
    super.key,
    required this.currentIndex,
    required this.isUr,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final labels = isUr
        ? ['ہوم', 'تلاش', 'پوچھیں', 'شہر', 'نماز']
        : ['Home', 'Explore', 'Ask DIS', 'City', 'Prayer'];

    return SafeArea(
      top: false,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(14, 0, 14, 10),
        child: Container(
          height: 66,
          decoration: BoxDecoration(
            gradient: isDark
                ? const LinearGradient(
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                    colors: [Color(0xEB142033), Color(0xEB10262B)],
                  )
                : null,
            color: isDark ? null : DisColors.surface.withValues(alpha: 0.96),
            borderRadius: BorderRadius.circular(24),
            border: Border.all(
              color: isDark
                  ? Colors.white.withValues(alpha: 0.14)
                  : const Color(0xFFE5E7EB),
            ),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withValues(alpha: isDark ? 0.38 : 0.08),
                blurRadius: 22,
                offset: const Offset(0, 8),
              ),
            ],
          ),
          child: Row(
            children: [
              _item(
                index: 0,
                isDark: isDark,
                icon: Icons.home_outlined,
                activeIcon: Icons.home_rounded,
                label: labels[0],
              ),
              _item(
                index: 1,
                isDark: isDark,
                icon: Icons.explore_outlined,
                activeIcon: Icons.explore_rounded,
                label: labels[1],
              ),
              _item(
                index: 2,
                isDark: isDark,
                icon: Icons.auto_awesome_outlined,
                activeIcon: Icons.auto_awesome_rounded,
                label: labels[2],
                showAiBadge: true,
              ),
              _item(
                index: 3,
                isDark: isDark,
                icon: Icons.location_city_outlined,
                activeIcon: Icons.location_city_rounded,
                label: labels[3],
              ),
              _item(
                index: 4,
                isDark: isDark,
                icon: Icons.nights_stay_outlined,
                activeIcon: Icons.nights_stay_rounded,
                label: labels[4],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _item({
    required int index,
    required bool isDark,
    required IconData icon,
    required IconData activeIcon,
    required String label,
    bool showAiBadge = false,
  }) {
    final selected = currentIndex == index;
    final activeColor = isDark ? Colors.white : DisColors.blue;
    final idleColor = isDark
        ? Colors.white.withValues(alpha: 0.52)
        : DisColors.slate500;

    return Expanded(
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: () => onTap(index),
        child: Stack(
          alignment: Alignment.center,
          children: [
            // Luminous top indicator bar on active tab
            Positioned(
              top: 0,
              child: AnimatedContainer(
                duration: const Duration(milliseconds: 220),
                curve: Curves.easeOutCubic,
                width: selected ? 28 : 0,
                height: 2.5,
                decoration: BoxDecoration(
                  color: isDark ? Colors.white : DisColors.blue,
                  borderRadius: BorderRadius.circular(2),
                  boxShadow: selected && isDark
                      ? [
                          BoxShadow(
                            color: Colors.white.withValues(alpha: 0.7),
                            blurRadius: 8,
                          ),
                        ]
                      : null,
                ),
              ),
            ),
            Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                Stack(
                  clipBehavior: Clip.none,
                  children: [
                    Icon(
                      selected ? activeIcon : icon,
                      size: 22,
                      color: selected ? activeColor : idleColor,
                    ),
                    if (showAiBadge)
                      Positioned(
                        top: -5,
                        right: -13,
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 4,
                            vertical: 1,
                          ),
                          decoration: BoxDecoration(
                            gradient: const LinearGradient(
                              colors: [Color(0xFF34D399), Color(0xFF38BDF8)],
                            ),
                            borderRadius: BorderRadius.circular(6),
                          ),
                          child: const Text(
                            'AI',
                            style: TextStyle(
                              color: Color(0xFF06201D),
                              fontSize: 8,
                              fontWeight: FontWeight.w900,
                              height: 1.1,
                            ),
                          ),
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 4),
                Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                    fontSize: 10.5,
                    fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
                    color: selected ? activeColor : idleColor,
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
