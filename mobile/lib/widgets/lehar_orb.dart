import 'dart:math' as math;
import 'dart:ui' as ui;
import 'package:flutter/material.dart';
import 'package:flutter/scheduler.dart';

enum AiOrbState { idle, listening, thinking, speaking }

/// What the assistant is doing now. The chat screen sets it; the orb in the tab bar follows it.
final leharState = ValueNotifier<AiOrbState>(AiOrbState.idle);

/// Live 3D glass orb (shaders/lehar.frag) that flows from one assistant state to the next.
class LeharOrb extends StatefulWidget {
  final double size;

  const LeharOrb({super.key, required this.size});

  @override
  State<LeharOrb> createState() => _LeharOrbState();
}

class _LeharOrbState extends State<LeharOrb> with SingleTickerProviderStateMixin {
  static final Future<ui.FragmentProgram> _program =
      ui.FragmentProgram.fromAsset('shaders/lehar.frag');
  static const _speed = [0.55, 3.2, 2.1, 2.3];

  final _frame = ValueNotifier<int>(0);
  final _weights = [1.0, 0.0, 0.0, 0.0];
  final _phases = [0.0, 0.0, 0.0, 0.0];
  late final Ticker _ticker;
  ui.FragmentShader? _shader;
  Duration _last = Duration.zero;
  bool _still = false;

  @override
  void initState() {
    super.initState();
    _ticker = createTicker(_tick);
    leharState.addListener(_onState);
    _program.then((p) {
      if (mounted) setState(() => _shader = p.fragmentShader());
    }).catchError((Object e) {
      debugPrint('Lehar shader unavailable: $e'); // the plain icon stays
    });
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _still = MediaQuery.disableAnimationsOf(context);
    if (_still) {
      _ticker.stop();
      _onState();
    } else if (!_ticker.isActive) {
      _last = Duration.zero;
      _ticker.start();
    }
  }

  void _onState() {
    if (!_still) return;
    for (var i = 0; i < 4; i++) {
      _weights[i] = i == leharState.value.index ? 1 : 0;
    }
    _frame.value++;
  }

  void _tick(Duration now) {
    // about 30 frames a second: smooth at this size, and easy on the battery
    if ((now - _last).inMilliseconds < 30) return;
    final dt = math.min(0.05, (now - _last).inMicroseconds / 1e6);
    _last = now;
    final ease = 1 - math.exp(-dt * 4.2);
    for (var i = 0; i < 4; i++) {
      _weights[i] += ((i == leharState.value.index ? 1 : 0) - _weights[i]) * ease;
      _phases[i] += _speed[i] * dt;
    }
    _frame.value++;
  }

  @override
  void dispose() {
    leharState.removeListener(_onState);
    _ticker.dispose();
    _shader?.dispose();
    _frame.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final shader = _shader;
    return SizedBox.square(
      dimension: widget.size,
      child: shader == null
          ? Icon(Icons.auto_awesome_outlined, size: widget.size * 0.65)
          : RepaintBoundary(
              child: CustomPaint(
                painter: _LeharPainter(
                  shader,
                  _weights,
                  _phases,
                  MediaQuery.devicePixelRatioOf(context),
                  _frame,
                ),
              ),
            ),
    );
  }
}

class _LeharPainter extends CustomPainter {
  final ui.FragmentShader shader;
  final List<double> weights;
  final List<double> phases;
  final double pixelRatio;

  _LeharPainter(this.shader, this.weights, this.phases, this.pixelRatio, Listenable frame)
      : super(repaint: frame);

  @override
  void paint(Canvas canvas, Size size) {
    // same order as the uniforms in lehar.frag
    final values = [
      size.width, size.height,
      ...weights,
      ...phases,
      0.0, 0.0, // tilt
      // shortcut: gentle made-up voice level; feed the real microphone level when the orb is shown large
      0.25 + 0.2 * math.sin(phases[1] * 1.6),
      2.06 / (size.width * pixelRatio),
      0.0, // tap
    ];
    for (var i = 0; i < values.length; i++) {
      shader.setFloat(i, values[i]);
    }
    canvas.drawRect(Offset.zero & size, Paint()..shader = shader);
  }

  @override
  bool shouldRepaint(_LeharPainter old) => old.shader != shader || old.pixelRatio != pixelRatio;
}
