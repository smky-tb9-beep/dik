import 'package:flutter/material.dart';
import '../theme/dis_theme.dart';
import 'lehar_orb.dart';

/// Tab bar with a curved dip in the middle, where the live 3D Lehar orb sits half above the bar.
class DisBottomBar extends StatelessWidget {
  /// How far the orb rises above the bar.
  static const _raise = 32.0;
  static const _height = 66.0;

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
        ? ['ہوم', 'تلاش', 'لہر', 'شہر', 'نماز']
        : ['Home', 'Explore', 'Lehar', 'City', 'Prayer'];

    // the bar has a fixed height: larger names would be cut off
    return MediaQuery.withClampedTextScaling(maxScaleFactor: 1.2, child: CustomPaint(
      painter: _BarPainter(isDark),
      child: SafeArea(
        top: false,
        maintainBottomViewPadding: true, // keep clear of the gesture line while typing
        child: SizedBox(
          height: _raise + _height,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              _item(0, isDark, Icons.home_outlined, Icons.home_rounded, labels[0]),
              _item(1, isDark, Icons.explore_outlined, Icons.explore_rounded, labels[1]),
              _lehar(isDark, labels[2]),
              _item(3, isDark, Icons.location_city_outlined, Icons.location_city_rounded, labels[3]),
              _item(4, isDark, Icons.nights_stay_outlined, Icons.nights_stay_rounded, labels[4]),
            ],
          ),
        ),
      ),
    ));
  }

  Color _color(bool isDark, bool selected) => selected
      ? (isDark ? const Color(0xFF7DB0FF) : DisColors.blue)
      : (isDark ? Colors.white.withValues(alpha: 0.6) : DisColors.slate500);

  Widget _tab(int index, String label, double height, Widget child) {
    return Expanded(
      child: Semantics(
        button: true,
        selected: currentIndex == index,
        child: GestureDetector(
          behavior: HitTestBehavior.opaque,
          onTap: () => onTap(index),
          child: SizedBox(height: height, child: child),
        ),
      ),
    );
  }

  Widget _label(String text, Color color, bool selected) => SizedBox(
        height: 18,
        child: Text(
          text,
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: TextStyle(
            fontSize: 11.5,
            fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
            color: color,
          ),
        ),
      );

  Widget _item(int index, bool isDark, IconData icon, IconData activeIcon, String label) {
    final selected = currentIndex == index;
    final color = _color(isDark, selected);
    return _tab(
      index,
      label,
      _height,
      Column(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          Icon(selected ? activeIcon : icon, size: 25, color: color),
          const SizedBox(height: 4),
          _label(label, color, selected),
          const SizedBox(height: 4),
        ],
      ),
    );
  }

  Widget _lehar(bool isDark, String label) {
    final selected = currentIndex == 2;
    return _tab(
      2,
      label,
      _raise + _height,
      Column(
        children: [
          Container(
            width: 60,
            height: 60,
            margin: const EdgeInsets.only(top: 2),
            alignment: Alignment.center,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: Colors.white.withValues(alpha: isDark ? 0.08 : 0.55),
              border: Border.all(
                color: Colors.white.withValues(alpha: isDark ? 0.22 : 0.95),
                width: 1.5,
              ),
              boxShadow: [
                BoxShadow(
                  color: DisColors.orb2.withValues(alpha: isDark ? 0.30 : 0.22),
                  blurRadius: 14,
                ),
              ],
            ),
            child: const LeharOrb(size: 52),
          ),
          const Spacer(),
          _label(
            label,
            selected || isDark ? _color(isDark, selected) : DisColors.ink,
            selected,
          ),
          const SizedBox(height: 4),
        ],
      ),
    );
  }
}

class _BarPainter extends CustomPainter {
  final bool isDark;

  _BarPainter(this.isDark);

  Path _edge(Size size) {
    const top = DisBottomBar._raise;
    const depth = 38.0;
    final c = size.width / 2;
    return Path()
      ..moveTo(0, top)
      ..lineTo(c - 70, top)
      ..cubicTo(c - 40, top, c - 38, top + depth, c, top + depth)
      ..cubicTo(c + 38, top + depth, c + 40, top, c + 70, top)
      ..lineTo(size.width, top);
  }

  Path _shape(Size size) => _edge(size)
    ..lineTo(size.width, size.height)
    ..lineTo(0, size.height)
    ..close();

  @override
  void paint(Canvas canvas, Size size) {
    final shape = _shape(size);
    canvas.drawPath(
      shape.shift(const Offset(0, -2)),
      Paint()
        ..color = Colors.black.withValues(alpha: isDark ? 0.40 : 0.10)
        ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 8),
    );
    canvas.drawPath(
      shape,
      Paint()..color = isDark ? const Color(0xFF111B2B) : const Color(0xFFFCFDFE),
    );
    canvas.drawPath(
      _edge(size),
      Paint()
        ..style = PaintingStyle.stroke
        ..strokeWidth = 1.2
        ..color = Colors.white.withValues(alpha: isDark ? 0.14 : 1),
    );
  }

  // taps beside the orb, above the bar, go to the page behind
  @override
  bool hitTest(Offset position) => false;

  @override
  bool shouldRepaint(_BarPainter old) => old.isDark != isDark;
}
