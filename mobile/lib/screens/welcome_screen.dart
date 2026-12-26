import 'dart:math' as math;
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../theme/dis_theme.dart';

/// Luma-inspired orbital welcome screen tailored for DIS — Dera Ismail Khan.
class WelcomeScreen extends StatefulWidget {
  final bool isUr;
  final VoidCallback onToggleLang;
  final VoidCallback onGetStarted;

  const WelcomeScreen({
    super.key,
    required this.isUr,
    required this.onToggleLang,
    required this.onGetStarted,
  });

  @override
  State<WelcomeScreen> createState() => _WelcomeScreenState();
}

class _WelcomeScreenState extends State<WelcomeScreen>
    with SingleTickerProviderStateMixin {
  late final AnimationController _orbitCtrl;

  @override
  void initState() {
    super.initState();
    _orbitCtrl = AnimationController(
      vsync: this,
      duration: const Duration(seconds: 34),
    )..repeat();
  }

  @override
  void dispose() {
    _orbitCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final size = MediaQuery.of(context).size;
    final orbitSize = math.min(size.width * 0.94, 380.0);

    return Scaffold(
      backgroundColor: Colors.white,
      body: Stack(
        fit: StackFit.expand,
        children: [
          // Soft dreamy pastel ambient mesh (top sky-mint / blush -> crisp white bottom)
          const DecoratedBox(
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomCenter,
                colors: [
                  Color(0xFFE6F4F1),
                  Color(0xFFF3ECFA),
                  Color(0xFFFFFFFF),
                  Color(0xFFFFFFFF),
                ],
                stops: [0.0, 0.34, 0.68, 1.0],
              ),
            ),
          ),
          // Subtle warm-rose glow top right for depth
          Positioned(
            top: -60,
            right: -60,
            child: Container(
              width: 240,
              height: 240,
              decoration: BoxDecoration(
                shape: BoxShape.circle,
                gradient: RadialGradient(
                  colors: [
                    const Color(0xFFFDE2E8).withValues(alpha: 0.75),
                    const Color(0xFFFDE2E8).withValues(alpha: 0.0),
                  ],
                ),
              ),
            ),
          ),

          SafeArea(
            child: Column(
              children: [
                // Top-right subtle language switcher
                Align(
                  alignment: AlignmentDirectional.centerEnd,
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(16, 10, 16, 0),
                    child: Material(
                      color: Colors.white.withValues(alpha: 0.75),
                      borderRadius: BorderRadius.circular(20),
                      child: InkWell(
                        borderRadius: BorderRadius.circular(20),
                        onTap: () {
                          HapticFeedback.selectionClick();
                          widget.onToggleLang();
                        },
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 14,
                            vertical: 7,
                          ),
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(20),
                            border: Border.all(
                              color: DisColors.slate900.withValues(alpha: 0.08),
                            ),
                          ),
                          child: Text(
                            ur ? 'English' : 'اردو',
                            style: const TextStyle(
                              color: DisColors.slate900,
                              fontWeight: FontWeight.w700,
                              fontSize: 13,
                            ),
                          ),
                        ),
                      ),
                    ),
                  ),
                ),

                // Center Orbital Illustration
                Expanded(
                  child: Center(
                    child: SizedBox(
                      width: orbitSize,
                      height: orbitSize,
                      child: AnimatedBuilder(
                        animation: _orbitCtrl,
                        builder: (_, __) {
                          final t = _orbitCtrl.value * math.pi * 2;
                          final rInner = orbitSize * 0.27;
                          final rOuter = orbitSize * 0.43;

                          return Stack(
                            alignment: Alignment.center,
                            children: [
                              // Concentric translucent white orbital rings
                              _ring(orbitSize * 0.86),
                              _ring(orbitSize * 0.56),
                              _ring(orbitSize * 0.30),

                              // Center 4-point DIS Star
                              const _CenterSpark(),

                              // Inner Ring Badges (counter-clockwise)
                              _orbitBadge(
                                radius: rInner,
                                angle: -t - 0.55,
                                icon: Icons.nights_stay_rounded,
                                colors: const [
                                  Color(0xFF6366F1),
                                  Color(0xFF4338CA),
                                ],
                                size: 46,
                              ),
                              _orbitBadge(
                                radius: rInner,
                                angle: -t + 1.55,
                                icon: Icons.water_drop_rounded,
                                colors: const [
                                  Color(0xFFF43F5E),
                                  Color(0xFFDC2626),
                                ],
                                size: 44,
                              ),
                              _orbitBadge(
                                radius: rInner,
                                angle: -t + 3.65,
                                icon: Icons.medication_rounded,
                                colors: const [
                                  Color(0xFF14B8A6),
                                  Color(0xFF0D9488),
                                ],
                                size: 46,
                              ),

                              // Outer Ring Badges (clockwise)
                              _orbitBadge(
                                radius: rOuter,
                                angle: t - 1.15,
                                icon: Icons.location_on_rounded,
                                colors: const [
                                  Color(0xFF10B981),
                                  Color(0xFF0B6B4F),
                                ],
                                size: 52,
                              ),
                              _orbitBadge(
                                radius: rOuter,
                                angle: t + 0.15,
                                icon: Icons.store_mall_directory_rounded,
                                colors: const [
                                  Color(0xFFF59E0B),
                                  Color(0xFFD97706),
                                ],
                                size: 48,
                              ),
                              _orbitBadge(
                                radius: rOuter,
                                angle: t + 1.45,
                                icon: Icons.mic_rounded,
                                colors: const [
                                  Color(0xFF8B5CF6),
                                  Color(0xFF6D28D9),
                                ],
                                size: 48,
                              ),
                              _orbitBadge(
                                radius: rOuter,
                                angle: t + 2.70,
                                icon: Icons.work_rounded,
                                colors: const [
                                  Color(0xFF3B82F6),
                                  Color(0xFF1D4ED8),
                                ],
                                size: 46,
                              ),
                              _orbitBadge(
                                radius: rOuter,
                                angle: t + 3.95,
                                icon: Icons.campaign_rounded,
                                colors: const [
                                  Color(0xFFFB923C),
                                  Color(0xFFEA580C),
                                ],
                                size: 46,
                              ),
                            ],
                          );
                        },
                      ),
                    ),
                  ),
                ),

                // Brand Lockup & Headline (Luma-style clean typography)
                Padding(
                  padding: const EdgeInsets.fromLTRB(24, 0, 24, 22),
                  child: Column(
                    children: [
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            ur ? 'اپنا ڈیرہ' : 'Apna Dera',
                            style: TextStyle(
                              fontSize: 22,
                              fontWeight: FontWeight.w800,
                              letterSpacing: -0.6,
                              color: DisColors.slate500.withValues(alpha: 0.78),
                            ),
                          ),
                          const Padding(
                            padding: EdgeInsets.only(top: 2, left: 1),
                            child: Icon(
                              Icons.auto_awesome,
                              size: 13,
                              color: DisColors.brand,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: 10),
                      Text(
                        ur ? 'ڈیرہ اسماعیل خان' : 'Dera Ismail Khan',
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          fontSize: 31,
                          fontWeight: FontWeight.w800,
                          letterSpacing: -0.9,
                          height: 1.15,
                          color: DisColors.slate900,
                        ),
                      ),
                      const SizedBox(height: 2),
                      ShaderMask(
                        shaderCallback: (bounds) => const LinearGradient(
                          colors: [
                            Color(0xFF0B6B4F),
                            Color(0xFF0284C7),
                            Color(0xFF6366F1),
                          ],
                        ).createShader(bounds),
                        child: Text(
                          ur ? 'یہاں سے شروع' : 'Starts Here',
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            fontSize: 31,
                            fontWeight: FontWeight.w800,
                            letterSpacing: -0.9,
                            height: 1.18,
                            color: Colors.white,
                          ),
                        ),
                      ),
                      const SizedBox(height: 28),
                      SizedBox(
                        width: double.infinity,
                        height: 56,
                        child: FilledButton(
                          style: FilledButton.styleFrom(
                            backgroundColor: const Color(0xFF0B0F17),
                            foregroundColor: Colors.white,
                            shape: const StadiumBorder(),
                            textStyle: const TextStyle(
                              fontSize: 16.5,
                              fontWeight: FontWeight.w700,
                              letterSpacing: -0.1,
                            ),
                          ),
                          onPressed: () {
                            HapticFeedback.mediumImpact();
                            widget.onGetStarted();
                          },
                          child: Text(ur ? 'شروع کریں' : 'Get Started'),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _ring(double diameter) {
    return Container(
      width: diameter,
      height: diameter,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        border: Border.all(
          color: Colors.white.withValues(alpha: 0.9),
          width: 1.4,
        ),
      ),
    );
  }

  Widget _orbitBadge({
    required double radius,
    required double angle,
    required IconData icon,
    required List<Color> colors,
    required double size,
  }) {
    final dx = math.cos(angle) * radius;
    final dy = math.sin(angle) * radius;
    return Transform.translate(
      offset: Offset(dx, dy),
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          gradient: LinearGradient(
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
            colors: colors,
          ),
          border: Border.all(color: Colors.white, width: 2.5),
          boxShadow: [
            BoxShadow(
              color: colors.last.withValues(alpha: 0.28),
              blurRadius: 14,
              offset: const Offset(0, 6),
            ),
          ],
        ),
        child: Icon(icon, color: Colors.white, size: size * 0.48),
      ),
    );
  }
}

/// Custom 4-point Luma-style gradient star centerpiece.
class _CenterSpark extends StatelessWidget {
  const _CenterSpark();

  @override
  Widget build(BuildContext context) {
    return CustomPaint(
      size: const Size(62, 62),
      painter: _SparkPainter(),
    );
  }
}

class _SparkPainter extends CustomPainter {
  @override
  void paint(Canvas canvas, Size size) {
    final w = size.width;
    final h = size.height;
    final cx = w / 2;
    final cy = h / 2;
    final path = Path()
      ..moveTo(cx, 0)
      ..quadraticBezierTo(cx, cy, w, cy)
      ..quadraticBezierTo(cx, cy, cx, h)
      ..quadraticBezierTo(cx, cy, 0, cy)
      ..quadraticBezierTo(cx, cy, cx, 0)
      ..close();

    final paint = Paint()
      ..shader = const LinearGradient(
        begin: Alignment.topLeft,
        end: Alignment.bottomRight,
        colors: [
          Color(0xFF10B981),
          Color(0xFF0284C7),
          Color(0xFF6366F1),
        ],
      ).createShader(Rect.fromLTWH(0, 0, w, h));

    canvas.drawShadow(path, const Color(0xFF0B6B4F).withValues(alpha: 0.35), 10, false);
    canvas.drawPath(path, paint);
  }

  @override
  bool shouldRepaint(covariant CustomPainter oldDelegate) => false;
}
