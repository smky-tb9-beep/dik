import 'dart:math' as math;
import 'package:flutter/material.dart';
import '../theme/dis_theme.dart';

enum AiOrbState { idle, listening, thinking, speaking }

/// Living animated AI orb with layered radial glow and state-reactive pulse rings.
class AiOrb extends StatefulWidget {
  final double size;
  final AiOrbState state;
  final VoidCallback? onTap;

  const AiOrb({
    super.key,
    this.size = 84,
    this.state = AiOrbState.idle,
    this.onTap,
  });

  @override
  State<AiOrb> createState() => _AiOrbState();
}

class _AiOrbState extends State<AiOrb> with SingleTickerProviderStateMixin {
  late final AnimationController _ctrl;

  @override
  void initState() {
    super.initState();
    _ctrl = AnimationController(
      vsync: this,
      duration: _durationFor(widget.state),
    )..repeat();
  }

  @override
  void didUpdateWidget(covariant AiOrb oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.state != widget.state) {
      _ctrl.duration = _durationFor(widget.state);
      _ctrl.repeat();
    }
  }

  Duration _durationFor(AiOrbState s) {
    switch (s) {
      case AiOrbState.listening:
        return const Duration(milliseconds: 1100);
      case AiOrbState.thinking:
        return const Duration(milliseconds: 1400);
      case AiOrbState.speaking:
        return const Duration(milliseconds: 1300);
      case AiOrbState.idle:
        return const Duration(milliseconds: 3400);
    }
  }

  @override
  void dispose() {
    _ctrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final s = widget.size;
    final listening = widget.state == AiOrbState.listening;
    final thinking = widget.state == AiOrbState.thinking;
    final speaking = widget.state == AiOrbState.speaking;

    final glowColor = listening
        ? DisColors.danger
        : speaking
            ? const Color(0xFF06B6D4)
            : DisColors.orb2;

    final colors = listening
        ? const [Color(0xFFFCA5A5), Color(0xFFEF4444), Color(0xFF7F1D1D)]
        : speaking
            ? const [Color(0xFFA5F3FC), Color(0xFF06B6D4), Color(0xFF0F172A)]
            : const [DisColors.orb3, DisColors.orb2, Color(0xFF064E3B)];

    final icon = listening
        ? Icons.stop_rounded
        : speaking
            ? Icons.graphic_eq_rounded
            : thinking
                ? Icons.auto_awesome_rounded
                : Icons.mic_rounded;

    return GestureDetector(
      onTap: widget.onTap,
      child: AnimatedBuilder(
        animation: _ctrl,
        builder: (_, __) {
          final wave = math.sin(_ctrl.value * math.pi * 2);
          final scale = 1.0 + (listening ? 0.07 : 0.03) * wave;
          final ringProgress = _ctrl.value;

          return SizedBox(
            width: s * 1.45,
            height: s * 1.45,
            child: Stack(
              alignment: Alignment.center,
              children: [
                if (listening || speaking || thinking)
                  Transform.scale(
                    scale: 0.95 + ringProgress * 0.45,
                    child: Container(
                      width: s,
                      height: s,
                      decoration: BoxDecoration(
                        shape: BoxShape.circle,
                        border: Border.all(
                          color: glowColor.withValues(
                            alpha: (1.0 - ringProgress) * 0.55,
                          ),
                          width: 2.2,
                        ),
                      ),
                    ),
                  ),
                Transform.scale(
                  scale: scale,
                  child: Container(
                    width: s,
                    height: s,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      gradient: RadialGradient(
                        center: Alignment(
                          0.28 * math.cos(_ctrl.value * math.pi * 2),
                          0.28 * math.sin(_ctrl.value * math.pi * 2) - 0.2,
                        ),
                        radius: 0.85,
                        colors: colors,
                      ),
                      boxShadow: [
                        BoxShadow(
                          color: glowColor.withValues(
                            alpha: listening ? 0.5 : 0.32,
                          ),
                          blurRadius: s * 0.35,
                          spreadRadius: 1,
                        ),
                      ],
                    ),
                    child: Icon(
                      icon,
                      color: Colors.white,
                      size: s * 0.42,
                    ),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}
