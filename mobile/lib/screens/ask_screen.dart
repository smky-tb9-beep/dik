import 'dart:async';
import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_tts/flutter_tts.dart';
import 'package:geolocator/geolocator.dart';
import 'package:path_provider/path_provider.dart';
import 'package:record/record.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';
import '../widgets/business_card.dart';
import 'donors_screen.dart';
import 'jobs_screen.dart';
import 'notices_screen.dart';
import '../widgets/lehar_orb.dart';

class _ChatTurn {
  final bool isUser;
  final String text;
  final String? question;
  final String? intent;
  final String? source;
  final List<Map<String, dynamic>> cards;
  final List<Map<String, dynamic>> jobs;
  final List<Map<String, dynamic>> notices;
  final List<Map<String, dynamic>> blood;
  final List<String> followups;
  final Map<String, dynamic>? seeAll;
  int? feedback; // 1 or -1

  _ChatTurn({
    required this.isUser,
    required this.text,
    this.question,
    this.intent,
    this.source,
    this.cards = const [],
    this.jobs = const [],
    this.notices = const [],
    this.blood = const [],
    this.followups = const [],
    this.seeAll,
  });
}

/// Gemini × Grok inspired minimal AI chat & voice screen for DIS.
class AskScreen extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final VoidCallback? onOpenDrawer;
  final VoidCallback? onOpenDonors;
  final VoidCallback? onOpenRates;

  /// The module this was opened from, with its name; it helps a question that names no subject.
  final String? module, moduleTitle;
  final VoidCallback? onClearModule;

  /// Opens the full list behind an answer.
  final void Function(Map<String, dynamic> seeAll)? onSeeAll;

  const AskScreen({
    super.key,
    required this.api,
    required this.isUr,
    this.onOpenDrawer,
    this.onOpenDonors,
    this.onOpenRates,
    this.module,
    this.moduleTitle,
    this.onClearModule,
    this.onSeeAll,
  });

  @override
  State<AskScreen> createState() => _AskScreenState();
}

class _AskScreenState extends State<AskScreen> {
  final _ctrl = TextEditingController();
  final _scroll = ScrollController();
  final _recorder = AudioRecorder();
  final _player = AudioPlayer();
  final _tts = FlutterTts();
  final List<_ChatTurn> _turns = [];

  bool _sending = false;
  bool _recording = false;
  bool _transcribing = false;
  bool _autoSpeak = true;
  bool _useGps = false;
  bool _hasText = false;
  double? _lat;
  double? _lng;
  String? _speakingText;
  int _recordSecs = 0;
  Timer? _recordTimer;

  @override
  void initState() {
    super.initState();
    _ctrl.addListener(() {
      final nonEmpty = _ctrl.text.trim().isNotEmpty;
      if (nonEmpty != _hasText) setState(() => _hasText = nonEmpty);
    });
    _tts.setCompletionHandler(() {
      if (mounted) setState(() => _speakingText = null);
    });
    _tts.setErrorHandler((_) {
      if (mounted) setState(() => _speakingText = null);
    });
  }

  @override
  void setState(VoidCallback fn) {
    super.setState(fn);
    leharState.value = _recording
        ? AiOrbState.listening
        : (_sending || _transcribing)
            ? AiOrbState.thinking
            : _speakingText != null
                ? AiOrbState.speaking
                : AiOrbState.idle;
  }

  @override
  void dispose() {
    _recordTimer?.cancel();
    _ctrl.dispose();
    _scroll.dispose();
    _recorder.dispose();
    _player.dispose();
    _tts.stop();
    super.dispose();
  }

  Future<void> _toggleGps() async {
    HapticFeedback.selectionClick();
    if (_useGps) {
      setState(() => _useGps = false);
      return;
    }
    try {
      final enabled = await Geolocator.isLocationServiceEnabled();
      if (!enabled) {
        _snack(widget.isUr ? 'لوکیشن سروس آن کریں' : 'Turn on Location services');
        return;
      }
      var perm = await Geolocator.checkPermission();
      if (perm == LocationPermission.denied) {
        perm = await Geolocator.requestPermission();
      }
      if (perm == LocationPermission.denied ||
          perm == LocationPermission.deniedForever) {
        _snack(widget.isUr ? 'لوکیشن کی اجازت درکار ہے' : 'Location permission needed');
        return;
      }
      final pos = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.medium,
          timeLimit: Duration(seconds: 8),
        ),
      );
      if (!mounted) return;
      setState(() {
        _lat = pos.latitude;
        _lng = pos.longitude;
        _useGps = true;
      });
    } catch (_) {
      _snack(widget.isUr ? 'لوکیشن حاصل نہیں ہو سکی' : 'Could not fetch GPS');
    }
  }

  Future<void> _cancelRecording() async {
    _recordTimer?.cancel();
    if (_recording) {
      try {
        await _recorder.stop();
      } catch (_) {}
      if (mounted) {
        setState(() {
          _recording = false;
          _recordSecs = 0;
        });
      }
    }
  }

  Future<void> _toggleMic() async {
    HapticFeedback.mediumImpact();
    if (_sending || _transcribing) return;
    if (_recording) {
      _recordTimer?.cancel();
      final path = await _recorder.stop();
      setState(() {
        _recording = false;
        _recordSecs = 0;
        _transcribing = true;
      });
      if (path != null && path.isNotEmpty) {
        try {
          final text = await widget.api.transcribeAudio(path);
          if (!mounted) return;
          setState(() => _transcribing = false);
          if (text.trim().isNotEmpty) {
            await _send(text, forceSpeak: true);
          } else {
            _snack(widget.isUr ? 'آواز سمجھ نہیں آئی' : 'Could not hear a question');
          }
        } catch (e) {
          if (!mounted) return;
          setState(() => _transcribing = false);
          _snack(e.toString());
        }
      } else {
        if (mounted) setState(() => _transcribing = false);
      }
      return;
    }

    try {
      await _player.stop();
      await _tts.stop();
      if (mounted) setState(() => _speakingText = null);

      if (!await _recorder.hasPermission()) {
        _snack(widget.isUr
            ? 'مائیکروفون کی اجازت درکار ہے'
            : 'Microphone permission is required');
        return;
      }
      final dir = await getTemporaryDirectory();
      final outPath =
          '${dir.path}/dis_voice_${DateTime.now().millisecondsSinceEpoch}.m4a';
      await _recorder.start(
        const RecordConfig(encoder: AudioEncoder.aacLc, bitRate: 64000),
        path: outPath,
      );
      if (mounted) {
        setState(() {
          _recording = true;
          _recordSecs = 0;
        });
        _recordTimer?.cancel();
        _recordTimer = Timer.periodic(const Duration(seconds: 1), (_) {
          if (!mounted) return;
          setState(() => _recordSecs++);
          if (_recordSecs >= 25) _toggleMic();
        });
      }
    } catch (_) {
      _snack(widget.isUr ? 'ریکارڈنگ شروع نہیں ہو سکی' : 'Could not start recording');
    }
  }

  Future<void> _speak(String text) async {
    final clean = text.trim();
    if (clean.isEmpty) return;
    if (_speakingText == clean) {
      await _player.stop();
      await _tts.stop();
      if (mounted) setState(() => _speakingText = null);
      return;
    }
    await _player.stop();
    await _tts.stop();
    if (mounted) setState(() => _speakingText = clean);

    try {
      final bytes = await widget.api.speakBytes(clean);
      await _player.play(BytesSource(bytes));
      _player.onPlayerComplete.first.then((_) {
        if (mounted && _speakingText == clean) {
          setState(() => _speakingText = null);
        }
      });
      return;
    } catch (_) {}

    try {
      final isUrdu = RegExp(r'[\u0600-\u06FF]').hasMatch(clean);
      await _tts.setLanguage(isUrdu ? 'ur-PK' : 'en-US');
      await _tts.setSpeechRate(0.48);
      await _tts.setVolume(1.0);
      await _tts.speak(clean);
    } catch (_) {
      if (mounted) setState(() => _speakingText = null);
      _snack(widget.isUr ? 'آواز دستیاب نہیں' : 'Voice playback unavailable');
    }
  }

  void _snack(String msg) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(msg)));
  }

  Future<void> _send(String raw, {bool forceSpeak = false}) async {
    final q = raw.trim();
    if (q.isEmpty || _sending) return;
    _ctrl.clear();

    final history = <Map<String, String>>[];
    for (final t in _turns.reversed.take(4).toList().reversed) {
      history.add({
        'role': t.isUser ? 'user' : 'assistant',
        'content': t.text.length > 200 ? t.text.substring(0, 200) : t.text,
      });
    }

    setState(() {
      _turns.add(_ChatTurn(isUser: true, text: q));
      _sending = true;
    });
    _scrollDown();

    try {
      final res = await widget.api.ask(
        q,
        lat: _useGps ? _lat : null,
        lng: _useGps ? _lng : null,
        history: history,
        module: widget.module,
      );
      if (!mounted) return;
      final replyText = res['text']?.toString() ?? '';
      final cards = (res['cards'] as List? ?? [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
      final followups = (res['followups'] as List? ?? [])
          .map((e) => e.toString())
          .toList();
      setState(() {
        _turns.add(
          _ChatTurn(
            isUser: false,
            text: replyText,
            question: q,
            intent: res['intent']?.toString(),
            source: res['source']?.toString(),
            cards: cards,
            jobs: (res['jobs'] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList(),
            notices: (res['notices'] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList(),
            blood: (res['blood'] as List? ?? []).map((e) => Map<String, dynamic>.from(e as Map)).toList(),
            followups: followups,
            seeAll: res['see_all'] is Map ? Map<String, dynamic>.from(res['see_all'] as Map) : null,
          ),
        );
        _sending = false;
      });
      if ((forceSpeak || _autoSpeak) && replyText.trim().isNotEmpty) {
        _speak(replyText);
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _turns.add(
          _ChatTurn(
            isUser: false,
            text: widget.isUr
                ? 'جواب حاصل نہیں ہو سکا۔ براہ کرم انٹرنیٹ چیک کریں۔'
                : 'Could not get an answer right now. ($e)',
          ),
        );
        _sending = false;
      });
    }
    _scrollDown();
  }

  void _clearChat() {
    HapticFeedback.selectionClick();
    _player.stop();
    _tts.stop();
    setState(() {
      _turns.clear();
      _speakingText = null;
    });
  }

  void _scrollDown() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) {
        _scroll.animateTo(
          _scroll.position.maxScrollExtent + 160,
          duration: const Duration(milliseconds: 280),
          curve: Curves.easeOutCubic,
        );
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;

    return ColoredBox(
      color: isDark ? DisColors.darkBg : Colors.white,
      child: SafeArea(
        child: Column(
          children: [
            // 1. Grok-style Minimal Top Bar
            Padding(
              padding: const EdgeInsets.fromLTRB(8, 6, 8, 4),
              child: Row(
                children: [
                  IconButton(
                    onPressed: widget.onOpenDrawer,
                    icon: const Icon(Icons.drag_handle_rounded, size: 24),
                  ),
                  const Spacer(),
                  Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Container(
                        width: 8,
                        height: 8,
                        decoration: BoxDecoration(
                          shape: BoxShape.circle,
                          color: _recording
                              ? DisColors.danger
                              : (_sending || _transcribing)
                                  ? DisColors.amber
                                  : DisColors.orb2,
                        ),
                      ),
                      const SizedBox(width: 7),
                      Text(
                        ur ? 'لہر' : 'Lehar',
                        style: theme.textTheme.titleMedium?.copyWith(
                          fontWeight: FontWeight.w800,
                          fontSize: 16.5,
                          letterSpacing: -0.3,
                        ),
                      ),
                    ],
                  ),
                  const Spacer(),
                  IconButton(
                    tooltip: ur ? 'نئی گفتگو' : 'New chat',
                    onPressed: _turns.isNotEmpty ? _clearChat : null,
                    icon: Icon(
                      Icons.edit_square,
                      size: 20,
                      color: _turns.isNotEmpty
                          ? (isDark ? Colors.white : DisColors.slate900)
                          : theme.colorScheme.onSurfaceVariant.withValues(alpha: 0.35),
                    ),
                  ),
                ],
              ),
            ),

            // 2. Main Body: Grok Mode Tiles + Gemini Centered Greeting OR Chat Stream
            Expanded(
              child: _turns.isEmpty
                  ? _buildEmptyCanvas(context, ur, isDark)
                  : _buildChat(context, ur),
            ),

            if (widget.moduleTitle != null)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: InputChip(
                    label: Text(ur ? 'موضوع: ${widget.moduleTitle}' : 'Asking about: ${widget.moduleTitle}'),
                    onDeleted: widget.onClearModule,
                    deleteButtonTooltipMessage: ur ? 'ہٹائیں' : 'Remove',
                  ),
                ),
              ),
            // 3. Grok × Gemini Two-Row Minimal Composer
            _buildComposer(context, ur, isDark),
          ],
        ),
      ),
    );
  }

  Widget _buildEmptyCanvas(BuildContext context, bool ur, bool isDark) {
    final modes = [
      (
        icon: Icons.storefront_outlined,
        label: ur ? 'ڈائریکٹری' : 'Directory',
        prompt: ur ? 'صدر میں فارمیسی' : 'Pharmacy in Saddar',
      ),
      (
        icon: Icons.store_mall_directory_outlined,
        label: ur ? 'منڈی ریٹ' : 'Mandi',
        prompt: ur ? 'آج ٹماٹر کا ریٹ' : 'Tomato rate today',
      ),
      (
        icon: Icons.water_drop_outlined,
        label: ur ? 'خون عطیہ' : 'Donors',
        prompt: ur ? 'O+ خون عطیہ دہندہ' : 'O+ blood donor',
      ),
      (
        icon: Icons.nights_stay_outlined,
        label: ur ? 'نماز' : 'Prayer',
        prompt: ur ? 'اگلی نماز کا وقت' : 'Next prayer time',
      ),
      (
        icon: Icons.work_outline_rounded,
        label: ur ? 'ملازمتیں' : 'Jobs',
        prompt: ur ? 'ڈی آئی خان میں ملازمتیں' : 'Latest jobs in D.I. Khan',
      ),
    ];

    return Column(
      children: [
        const SizedBox(height: 10),
        // Grok-style Horizontal White Squircle Mode Tiles
        SizedBox(
          height: 98,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 18),
            itemCount: modes.length,
            separatorBuilder: (_, __) => const SizedBox(width: 14),
            itemBuilder: (_, i) {
              final m = modes[i];
              return GestureDetector(
                onTap: () {
                  HapticFeedback.selectionClick();
                  _send(m.prompt);
                },
                child: SizedBox(
                  width: 68,
                  child: Column(
                    children: [
                      Container(
                        width: 62,
                        height: 62,
                        decoration: BoxDecoration(
                          color: isDark ? DisColors.darkSurface : Colors.white,
                          borderRadius: BorderRadius.circular(18),
                          border: Border.all(
                            color: isDark
                                ? DisColors.darkLine
                                : const Color(0xFFECEFF3),
                          ),
                          boxShadow: isDark
                              ? null
                              : [
                                  BoxShadow(
                                    color: DisColors.slate900.withValues(alpha: 0.045),
                                    blurRadius: 12,
                                    offset: const Offset(0, 4),
                                  ),
                                ],
                        ),
                        child: Icon(
                          m.icon,
                          size: 24,
                          color: isDark ? Colors.white70 : DisColors.slate700,
                        ),
                      ),
                      const SizedBox(height: 7),
                      Text(
                        m.label,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          fontSize: 12,
                          fontWeight: FontWeight.w600,
                          color: isDark ? Colors.white70 : DisColors.ink,
                        ),
                      ),
                    ],
                  ),
                ),
              );
            },
          ),
        ),

        const SizedBox(height: 6),
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(
              Icons.graphic_eq_rounded,
              size: 14,
              color: Theme.of(context).colorScheme.onSurfaceVariant.withValues(alpha: 0.7),
            ),
            const SizedBox(width: 6),
            Text(
              ur ? 'کوئی موڈ منتخب کریں یا بولیں' : 'Tap a mode or start speaking',
              style: TextStyle(
                fontSize: 12.5,
                fontWeight: FontWeight.w500,
                color: Theme.of(context).colorScheme.onSurfaceVariant.withValues(alpha: 0.75),
              ),
            ),
          ],
        ),

        // Gemini-style Pure Airy Centered Gradient Greeting
        Expanded(
          child: Center(
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 24),
              child: _recording
                  ? Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        const Icon(
                          Icons.graphic_eq_rounded,
                          size: 40,
                          color: DisColors.danger,
                        ),
                        const SizedBox(height: 8),
                        Text(
                          ur
                              ? 'سن رہا ہوں 0:${_recordSecs.toString().padLeft(2, '0')}'
                              : 'Listening 0:${_recordSecs.toString().padLeft(2, '0')}',
                          style: const TextStyle(
                            fontSize: 22,
                            fontWeight: FontWeight.w700,
                            color: DisColors.danger,
                          ),
                        ),
                      ],
                    )
                  : ShaderMask(
                      shaderCallback: (bounds) => const LinearGradient(
                        colors: [
                          Color(0xFF2563EB),
                          Color(0xFF7C3AED),
                          Color(0xFFD946EF),
                          Color(0xFF0B6B4F),
                        ],
                      ).createShader(bounds),
                      child: Text(
                        ur ? 'السلام علیکم' : 'Hello, D.I. Khan',
                        textAlign: TextAlign.center,
                        style: const TextStyle(
                          fontSize: 32,
                          fontWeight: FontWeight.w700,
                          letterSpacing: -0.8,
                          color: Colors.white,
                        ),
                      ),
                    ),
            ),
          ),
        ),
      ],
    );
  }

  Widget _buildComposer(BuildContext context, bool ur, bool isDark) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(14, 6, 14, 12),
      child: Container(
        padding: const EdgeInsets.fromLTRB(14, 6, 10, 10),
        decoration: BoxDecoration(
          color: isDark ? DisColors.darkSurface : const Color(0xFFFAFAFB),
          borderRadius: BorderRadius.circular(26),
          border: Border.all(
            color: _recording
                ? DisColors.danger
                : (isDark ? DisColors.darkLine : const Color(0xFFE5E7EB)),
            width: _recording ? 1.4 : 1,
          ),
          boxShadow: isDark
              ? null
              : [
                  BoxShadow(
                    color: DisColors.slate900.withValues(alpha: 0.04),
                    blurRadius: 14,
                    offset: const Offset(0, 4),
                  ),
                ],
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: _ctrl,
              textInputAction: TextInputAction.send,
              onSubmitted: _send,
              maxLines: 3,
              minLines: 1,
              decoration: InputDecoration(
                hintText: _recording
                    ? (ur ? 'ریکارڈنگ جاری ہے...' : 'Listening...')
                    : (ur ? 'ڈی آئی خان کے بارے میں پوچھیں...' : 'Ask Anything'),
                hintStyle: TextStyle(
                  color: Theme.of(context).colorScheme.onSurfaceVariant,
                  fontSize: 16,
                  fontWeight: FontWeight.w400,
                ),
                border: InputBorder.none,
                enabledBorder: InputBorder.none,
                focusedBorder: InputBorder.none,
                filled: false,
                contentPadding: const EdgeInsets.symmetric(
                  horizontal: 4,
                  vertical: 8,
                ),
              ),
            ),
            const SizedBox(height: 6),
            Row(
              children: [
                // Grok-style Pill Action Toggles
                _composerPill(
                  context,
                  icon: Icons.my_location_rounded,
                  label: ur ? 'قریب' : 'Near Me',
                  active: _useGps,
                  activeColor: DisColors.blue,
                  onTap: _toggleGps,
                ),
                const SizedBox(width: 8),
                _composerPill(
                  context,
                  icon: _autoSpeak ? Icons.volume_up_rounded : Icons.volume_off_rounded,
                  label: ur ? 'آواز' : 'Voice',
                  active: _autoSpeak,
                  activeColor: DisColors.brand,
                  onTap: () {
                    HapticFeedback.selectionClick();
                    setState(() => _autoSpeak = !_autoSpeak);
                    if (!_autoSpeak) {
                      _player.stop();
                      _tts.stop();
                      setState(() => _speakingText = null);
                    }
                  },
                ),
                const Spacer(),
                if (_recording)
                  IconButton(
                    visualDensity: VisualDensity.compact,
                    onPressed: _cancelRecording,
                    icon: const Icon(Icons.close_rounded, size: 20),
                  )
                else
                  IconButton(
                    visualDensity: VisualDensity.compact,
                    tooltip: ur ? 'مائیک' : 'Mic',
                    onPressed: _toggleMic,
                    icon: Icon(
                      Icons.mic_none_rounded,
                      size: 22,
                      color: Theme.of(context).colorScheme.onSurfaceVariant,
                    ),
                  ),
                const SizedBox(width: 4),
                // Solid Obsidian Circle CTA (Waveform for Voice / Arrow for Send)
                GestureDetector(
                  onTap: _recording
                      ? _toggleMic
                      : _hasText
                          ? () => _send(_ctrl.text)
                          : _toggleMic,
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 180),
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      color: _recording
                          ? DisColors.danger
                          : (isDark ? Colors.white : const Color(0xFF0B0F17)),
                    ),
                    child: Icon(
                      _recording
                          ? Icons.stop_rounded
                          : _hasText
                              ? Icons.arrow_upward_rounded
                              : Icons.graphic_eq_rounded,
                      size: 20,
                      color: _recording
                          ? Colors.white
                          : (isDark ? const Color(0xFF0B0F17) : Colors.white),
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _composerPill(
    BuildContext context, {
    required IconData icon,
    required String label,
    required bool active,
    required Color activeColor,
    required VoidCallback onTap,
  }) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return Material(
      color: active
          ? activeColor.withValues(alpha: isDark ? 0.22 : 0.1)
          : (isDark ? DisColors.darkBg : Colors.white),
      borderRadius: BorderRadius.circular(20),
      child: InkWell(
        borderRadius: BorderRadius.circular(20),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 7),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(20),
            border: Border.all(
              color: active
                  ? activeColor.withValues(alpha: 0.4)
                  : (isDark ? DisColors.darkLine : const Color(0xFFE5E7EB)),
            ),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                icon,
                size: 15,
                color: active
                    ? activeColor
                    : (isDark ? Colors.white70 : DisColors.slate700),
              ),
              const SizedBox(width: 5),
              Text(
                label,
                style: TextStyle(
                  fontSize: 12.5,
                  fontWeight: FontWeight.w600,
                  color: active
                      ? activeColor
                      : (isDark ? Colors.white70 : DisColors.slate700),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _buildChat(BuildContext context, bool ur) {
    return ListView.builder(
      controller: _scroll,
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
      itemCount: _turns.length + (_sending || _transcribing ? 1 : 0),
      itemBuilder: (_, i) {
        if (i == _turns.length) {
          return Padding(
            padding: const EdgeInsets.symmetric(vertical: 12),
            child: Row(
              children: [
                const SizedBox(
                  width: 16,
                  height: 16,
                  child: CircularProgressIndicator(strokeWidth: 2),
                ),
                const SizedBox(width: 10),
                Text(
                  _transcribing
                      ? (ur ? 'آواز سمجھی جا رہی ہے...' : 'Transcribing...')
                      : (ur ? 'جواب تیار ہو رہا ہے...' : 'Thinking...'),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        fontWeight: FontWeight.w600,
                      ),
                ),
              ],
            ),
          );
        }
        return _buildTurn(context, _turns[i]);
      },
    );
  }

  Widget _buildTurn(BuildContext context, _ChatTurn t) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;

    if (t.isUser) {
      return Align(
        alignment: AlignmentDirectional.centerEnd,
        child: Container(
          margin: const EdgeInsets.only(bottom: 16, left: 48),
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 11),
          decoration: BoxDecoration(
            color: isDark ? DisColors.slate800 : const Color(0xFFF1F5F9),
            borderRadius: BorderRadius.circular(20),
          ),
          child: Text(
            t.text,
            style: TextStyle(
              color: isDark ? Colors.white : DisColors.ink,
              fontSize: 15,
              fontWeight: FontWeight.w500,
            ),
          ),
        ),
      );
    }

    final isSpeaking = _speakingText == t.text.trim();
    final isAi = t.source == 'ai';

    return Padding(
      padding: const EdgeInsets.only(bottom: 20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.auto_awesome, size: 16, color: DisColors.brand),
              const SizedBox(width: 6),
              Text(
                isAi
                    ? (widget.isUr ? 'لہر' : 'Lehar')
                    : (widget.isUr ? 'مقامی ڈیٹا' : 'Local data'),
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: isAi ? DisColors.amber : DisColors.brand,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          SelectableText(
            t.text,
            style: theme.textTheme.bodyLarge?.copyWith(
              fontSize: 15.5,
              height: 1.55,
            ),
          ),
          if (t.question != null) ...[
            const SizedBox(height: 8),
            Row(
              children: [
                IconButton(
                  tooltip: widget.isUr ? 'سنیں' : 'Listen',
                  visualDensity: VisualDensity.compact,
                  onPressed: () => _speak(t.text),
                  icon: Icon(
                    isSpeaking ? Icons.stop_circle_rounded : Icons.volume_up_outlined,
                    size: 19,
                    color: isSpeaking ? DisColors.danger : theme.colorScheme.onSurfaceVariant,
                  ),
                ),
                IconButton(
                  tooltip: widget.isUr ? 'کاپی' : 'Copy',
                  visualDensity: VisualDensity.compact,
                  onPressed: () {
                    Clipboard.setData(ClipboardData(text: t.text));
                    _snack(widget.isUr ? 'کاپی ہو گیا' : 'Copied');
                  },
                  icon: Icon(
                    Icons.copy_rounded,
                    size: 16,
                    color: theme.colorScheme.onSurfaceVariant,
                  ),
                ),
                IconButton(
                  visualDensity: VisualDensity.compact,
                  onPressed: () {
                    setState(() => t.feedback = 1);
                    widget.api.askFeedback(
                      q: t.question!,
                      intent: t.intent ?? 'unknown',
                      source: t.source ?? 'local',
                      reward: 1,
                    );
                  },
                  icon: Icon(
                    t.feedback == 1 ? Icons.thumb_up_rounded : Icons.thumb_up_outlined,
                    size: 16,
                    color: t.feedback == 1 ? DisColors.brand : theme.colorScheme.onSurfaceVariant,
                  ),
                ),
                IconButton(
                  visualDensity: VisualDensity.compact,
                  onPressed: () {
                    setState(() => t.feedback = -1);
                    widget.api.askFeedback(
                      q: t.question!,
                      intent: t.intent ?? 'unknown',
                      source: t.source ?? 'local',
                      reward: -1,
                    );
                  },
                  icon: Icon(
                    t.feedback == -1 ? Icons.thumb_down_rounded : Icons.thumb_down_outlined,
                    size: 16,
                    color: t.feedback == -1 ? DisColors.danger : theme.colorScheme.onSurfaceVariant,
                  ),
                ),
              ],
            ),
          ],
          if (t.cards.isNotEmpty) ...[
            const SizedBox(height: 10),
            ...t.cards.map(
              (c) => Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: BusinessCard(
                  item: c,
                  isUr: widget.isUr,
                  api: widget.api,
                ),
              ),
            ),
          ],
          for (final j in t.jobs) Padding(padding: const EdgeInsets.only(top: 8), child: JobCard(job: j, api: widget.api, isUr: widget.isUr)),
          for (final n in t.notices) Padding(padding: const EdgeInsets.only(top: 8), child: NoticeCard(notice: n, api: widget.api, isUr: widget.isUr)),
          if (t.seeAll != null && widget.onSeeAll != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: OutlinedButton(
                onPressed: () => widget.onSeeAll!(t.seeAll!),
                child: Text(widget.isUr ? 'تمام ${t.seeAll!['total']} دیکھیں' : 'See all ${t.seeAll!['total']}'),
              ),
            ),
          if (t.intent == 'donors' && widget.onOpenDonors != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: OutlinedButton(
                onPressed: widget.onOpenDonors,
                child: Text(widget.isUr ? 'عطیہ دہندگان کی فہرست کھولیں' : 'Open the donors list'),
              ),
            ),
          if (t.intent == 'mandi' && widget.onOpenRates != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: OutlinedButton(onPressed: widget.onOpenRates, child: Text(widget.isUr ? 'تمام نرخ دیکھیں' : 'See all rates')),
            ),
          for (final r in t.blood) Padding(padding: const EdgeInsets.only(top: 8), child: BloodCard(request: r, api: widget.api, isUr: widget.isUr)),
          if (t.followups.isNotEmpty) ...[
            const SizedBox(height: 10),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: t.followups
                    .map(
                      (f) => Padding(
                        padding: const EdgeInsetsDirectional.only(end: 8),
                        child: ActionChip(
                          label: Text(
                            f,
                            style: const TextStyle(
                              fontSize: 12.5,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                          onPressed: () => _send(f),
                        ),
                      ),
                    )
                    .toList(),
              ),
            ),
          ],
        ],
      ),
    );
  }
}
