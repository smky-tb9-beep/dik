import 'package:flutter/material.dart';
import '../theme/dis_theme.dart';

/// Smooth animated shimmer skeleton box for loading states.
class ShimmerBox extends StatefulWidget {
  final double? width;
  final double height;
  final double radius;

  const ShimmerBox({
    super.key,
    this.width,
    required this.height,
    this.radius = 12,
  });

  @override
  State<ShimmerBox> createState() => _ShimmerBoxState();
}

class _ShimmerBoxState extends State<ShimmerBox>
    with SingleTickerProviderStateMixin {
  late final AnimationController _ctrl;

  @override
  void initState() {
    super.initState();
    _ctrl = AnimationController(
      vsync: this,
      duration: const Duration(milliseconds: 1200),
    )..repeat(reverse: true);
  }

  @override
  void dispose() {
    _ctrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final base = isDark ? const Color(0xFF1C2632) : const Color(0xFFE2E8F0);
    final hi = isDark ? const Color(0xFF283545) : const Color(0xFFF1F5F9);

    return AnimatedBuilder(
      animation: _ctrl,
      builder: (_, __) => Container(
        width: widget.width,
        height: widget.height,
        decoration: BoxDecoration(
          color: Color.lerp(base, hi, _ctrl.value),
          borderRadius: BorderRadius.circular(widget.radius),
        ),
      ),
    );
  }
}

class DirectorySkeletonList extends StatelessWidget {
  const DirectorySkeletonList({super.key});

  @override
  Widget build(BuildContext context) {
    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(16, 8, 16, 20),
      itemCount: 5,
      separatorBuilder: (_, __) => const SizedBox(height: 10),
      itemBuilder: (_, __) => Card(
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const ShimmerBox(width: 44, height: 44, radius: 12),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        ShimmerBox(
                          width: MediaQuery.of(context).size.width * 0.45,
                          height: 14,
                          radius: 6,
                        ),
                        const SizedBox(height: 8),
                        ShimmerBox(
                          width: MediaQuery.of(context).size.width * 0.3,
                          height: 11,
                          radius: 5,
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              const ShimmerBox(height: 34, radius: 10),
            ],
          ),
        ),
      ),
    );
  }
}

class HomeSkeleton extends StatelessWidget {
  const HomeSkeleton({super.key});

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 24),
      children: [
        const ShimmerBox(width: 180, height: 24, radius: 8),
        const SizedBox(height: 8),
        const ShimmerBox(width: 220, height: 13, radius: 6),
        const SizedBox(height: 16),
        const ShimmerBox(height: 48, radius: 16),
        const SizedBox(height: 16),
        const ShimmerBox(height: 82, radius: 20),
        const SizedBox(height: 16),
        const Row(
          children: [
            Expanded(child: ShimmerBox(height: 78, radius: 16)),
            SizedBox(width: 10),
            Expanded(child: ShimmerBox(height: 78, radius: 16)),
            SizedBox(width: 10),
            Expanded(child: ShimmerBox(height: 78, radius: 16)),
            SizedBox(width: 10),
            Expanded(child: ShimmerBox(height: 78, radius: 16)),
          ],
        ),
        const SizedBox(height: 18),
        GridView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          itemCount: 6,
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 3,
            mainAxisSpacing: 10,
            crossAxisSpacing: 10,
            childAspectRatio: 0.94,
          ),
          itemBuilder: (_, __) => const ShimmerBox(height: 90, radius: 16),
        ),
      ],
    );
  }
}

/// Smooth fade + gentle slide page route for secondary screens.
class DisPageRoute<T> extends PageRouteBuilder<T> {
  DisPageRoute({required WidgetBuilder builder})
      : super(
          transitionDuration: const Duration(milliseconds: 260),
          reverseTransitionDuration: const Duration(milliseconds: 220),
          pageBuilder: (ctx, _, __) => builder(ctx),
          transitionsBuilder: (ctx, anim, _, child) {
            final curved = CurvedAnimation(
              parent: anim,
              curve: Curves.easeOutCubic,
            );
            return FadeTransition(
              opacity: curved,
              child: SlideTransition(
                position: Tween<Offset>(
                  begin: const Offset(0, 0.05),
                  end: Offset.zero,
                ).animate(curved),
                child: child,
              ),
            );
          },
        );
}

/// Subtle color constant reference so DisColors stays imported cleanly.
Color shimmerAccent() => DisColors.brand;
