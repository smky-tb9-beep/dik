import 'dart:io';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';
import 'hours_field.dart';
import '../theme/module_style.dart';
import 'status_dot.dart';

bool _dark(BuildContext c) => Theme.of(c).brightness == Brightness.dark;

/// Inside a module, the module's own colour.
Color disAccent(BuildContext c) => ModuleScope.of(c)?.style.ink(_dark(c)) ?? (_dark(c) ? DisColors.orb2 : DisColors.brand);

ButtonStyle disPrimaryButton(BuildContext c) => FilledButton.styleFrom(
      backgroundColor: disAccent(c),
      foregroundColor: _dark(c) ? DisColors.slate900 : Colors.white,
      minimumSize: const Size(0, 46),
    );

/// Keeps phones and dates in order inside an Urdu line.
String ltr(Object? s) => '\u2066${s ?? ''}\u2069';

String isoDate(DateTime d) =>
    '${d.year}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

const _months = [
  ('Jan', 'جنوری'), ('Feb', 'فروری'), ('Mar', 'مارچ'), ('Apr', 'اپریل'), ('May', 'مئی'), ('Jun', 'جون'), //
  ('Jul', 'جولائی'), ('Aug', 'اگست'), ('Sep', 'ستمبر'), ('Oct', 'اکتوبر'), ('Nov', 'نومبر'), ('Dec', 'دسمبر'),
];

/// '2026-12-31' as "31 Dec 2026", or today and tomorrow in words.
String dayName(String ymd, bool ur) {
  final d = DateTime.tryParse('${ymd.length > 10 ? ymd.substring(0, 10) : ymd}T00:00:00Z');
  if (d == null) return ymd;
  final now = pakistanNow();
  final days = d.difference(DateTime.utc(now.year, now.month, now.day)).inDays;
  if (days == 0) return ur ? 'آج' : 'Today';
  if (days == 1) return ur ? 'کل' : 'Tomorrow';
  final m = _months[d.month - 1];
  return '${d.day} ${ur ? m.$2 : m.$1} ${d.year}';
}

/// '2026-12' as "Dec 2026".
String monthName(String ym, bool ur) {
  final m = _months[int.parse(ym.substring(5, 7)) - 1];
  return '${ur ? m.$2 : m.$1} ${ym.substring(0, 4)}';
}

/// '2026-12-31 14:30' as "2:30pm".
String clockTime(String at) => at.length < 16 ? '' : ltr(hoursTime(int.parse(at.substring(11, 13)) * 60 + int.parse(at.substring(14, 16))));

String dayTime(String at, bool ur) => '${dayName(at, ur)}${ur ? '،' : ','} ${clockTime(at)}';

/// Asks for a day, then a time; null when either is cancelled.
Future<String?> pickDateTime(BuildContext context, {required DateTime start, required DateTime first, required DateTime last}) async {
  final d = await showDatePicker(context: context, firstDate: first, lastDate: last, initialDate: start.isBefore(first) ? first : (start.isAfter(last) ? last : start));
  if (d == null || !context.mounted) return null;
  final t = await showTimePicker(context: context, initialTime: TimeOfDay.fromDateTime(start));
  return t == null ? null : '${isoDate(d)} ${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';
}

/// What people use the app for. A tick gives no role; our approval does.
Map<String, (IconData, String)> disUses(bool ur) => {
      'business': (Icons.storefront_outlined, ur ? 'میرا اپنا کاروبار ہے' : 'I own a business'),
      'donor': (Icons.water_drop_outlined, ur ? 'میں خون عطیہ کرنا چاہتا/چاہتی ہوں' : 'I want to donate blood'),
      'hire': (Icons.work_outline_rounded, ur ? 'مجھے ملازم چاہیے' : 'I want to hire'),
      'look': (Icons.search_rounded, ur ? 'صرف دیکھنا ہے' : 'Just looking'),
    };

class UsesPicker extends StatelessWidget {
  final Set<String> selected;
  final bool isUr;
  final VoidCallback onChanged;
  const UsesPicker({super.key, required this.selected, required this.isUr, required this.onChanged});

  @override
  Widget build(BuildContext context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            isUr ? 'آپ اپنا ڈیرہ کس لیے استعمال کریں گے؟' : 'What will you use Apna Dera for?',
            style: const TextStyle(fontWeight: FontWeight.w700),
          ),
          for (final e in disUses(isUr).entries)
            CheckboxListTile(
              contentPadding: EdgeInsets.zero,
              dense: true,
              activeColor: disAccent(context),
              secondary: Icon(e.value.$1, size: 20),
              title: Text(e.value.$2, style: const TextStyle(fontSize: 14.5)),
              value: selected.contains(e.key),
              onChanged: (v) {
                v == true ? selected.add(e.key) : selected.remove(e.key);
                onChanged();
              },
            ),
        ],
      );
}

class ReasonBox extends StatelessWidget {
  final String text;
  const ReasonBox(this.text, {super.key});

  @override
  Widget build(BuildContext context) => Container(
        width: double.infinity,
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: DisColors.danger.withValues(alpha: _dark(context) ? 0.16 : 0.07),
          borderRadius: BorderRadius.circular(12),
        ),
        child: Text(text, style: const TextStyle(height: 1.4)),
      );
}

/// One titled part of a form.
class FormPart extends StatelessWidget {
  final String title;
  final String? help;
  final List<Widget> children;
  const FormPart(this.title, {super.key, this.help, required this.children});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
            if (help != null)
              Text(
                help!,
                style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.4),
              ),
            for (final c in children) Padding(padding: const EdgeInsets.only(top: 14), child: c),
          ],
        ),
      ),
    );
  }
}

/// A full page with one form and its send button always in view. Closes with true once [send] succeeds.
class EntryForm extends StatefulWidget {
  final String title;
  final String sendLabel;
  final String? reason;
  final bool isUr;
  final Map<String, String> initial;
  final List<Widget> Function(EntryFormState f) parts;
  final Future<void> Function(Map<String, String> values) send;

  const EntryForm({
    super.key,
    required this.title,
    required this.sendLabel,
    this.reason,
    required this.isUr,
    this.initial = const {},
    required this.parts,
    required this.send,
  });

  @override
  State<EntryForm> createState() => EntryFormState();
}

class EntryFormState extends State<EntryForm> {
  final _form = GlobalKey<FormState>();
  final Map<String, TextEditingController> _ctrl = {};
  late final Map<String, String> _picked = Map.of(widget.initial);
  bool _busy = false;
  bool _locating = false;
  String? _error;

  /// The field the server named as wrong, and why.
  String? _badKey, _badText;
  String? _bad(String key) => _badKey == key ? _badText : null;

  bool get _ur => widget.isUr;

  TextEditingController _controller(String key) =>
      _ctrl.putIfAbsent(key, () => TextEditingController(text: _picked[key] ?? ''));

  /// What a field holds now.
  String value(String key) => _ctrl[key]?.text ?? _picked[key] ?? '';

  void set(String key, String v) => setState(() {
        _picked[key] = v;
        _ctrl[key]?.text = v;
      });

  @override
  void dispose() {
    for (final c in _ctrl.values) {
      c.dispose();
    }
    super.dispose();
  }

  Widget text(
    String key,
    String label, {
    int min = 1,
    required int max,
    int lines = 1,
    String? hint,
    TextInputType? keyboard,
  }) =>
      TextFormField(
        key: ValueKey('text-$key'), // forms swap fields; an old error must not stay under a new field
        controller: _controller(key),
        maxLength: max,
        minLines: lines,
        maxLines: lines == 1 ? 1 : lines + 4,
        keyboardType: keyboard ?? (lines > 1 ? TextInputType.multiline : null),
        textDirection: keyboard == TextInputType.phone || keyboard == TextInputType.url ? TextDirection.ltr : null,
        decoration: InputDecoration(labelText: label, hintText: hint, errorMaxLines: 3, counterText: '', alignLabelWithHint: true),
        validator: (v) {
          final n = (v ?? '').trim().length;
          if (n >= min) return _bad(key);
          if (n == 0) return _ur ? 'یہ خانہ پُر کریں' : 'Please fill this in';
          return _ur ? 'کم از کم $min حروف لکھیں' : 'Write at least $min letters';
        },
      );

  Widget phone(String key) => text(
        key,
        _ur ? 'فون نمبر' : 'Phone number',
        max: 20,
        hint: '0300-1234567',
        keyboard: TextInputType.phone,
      );

  /// [onPicked] gets the choice before and after.
  Widget pick(String key, String label, Map<String, String> options, {void Function(String was, String now)? onPicked}) => DropdownButtonFormField<String>(
        key: ValueKey('pick-$key'),
        initialValue: options.containsKey(_picked[key]) ? _picked[key] : null,
        isExpanded: true,
        decoration: InputDecoration(labelText: label),
        items: [for (final e in options.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
        validator: (v) => v == null ? (_ur ? 'ایک منتخب کریں' : 'Please choose one') : _bad(key),
        onChanged: (v) {
          final was = _picked[key] ?? '';
          setState(() => _picked[key] = v ?? '');
          onPicked?.call(was, v ?? '');
        },
      );

  /// Options to tap; a second tap undoes. [many]: every option is its own key, "name-option" = 1.
  Widget chips(String name, String? label, Map<String, String> options, {bool many = false, bool required = false}) => FormField<String>(
        key: ValueKey('chips-$name'),
        validator: (_) => required && value(name).isEmpty ? (_ur ? 'ایک منتخب کریں' : 'Please choose one') : _bad(name),
        builder: (field) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (label != null) Text(label, style: const TextStyle(fontWeight: FontWeight.w600)),
            Wrap(
              spacing: 8,
              children: [
                for (final MapEntry(key: k, value: text) in options.entries)
                  FilterChip(
                    label: Text(text),
                    selected: many ? value('$name-$k') == '1' : value(name) == k,
                    selectedColor: disAccent(context).withValues(alpha: 0.16),
                    checkmarkColor: disAccent(context),
                    onSelected: (on) => many ? set('$name-$k', on ? '1' : '') : set(name, on ? k : ''),
                  ),
              ],
            ),
            if (field.errorText != null) Text(field.errorText!, style: TextStyle(color: Theme.of(context).colorScheme.error, fontSize: 12.5)),
          ],
        ),
      );

  Widget date(String key, String label, {required DateTime first, required DateTime last, bool optional = false}) {
    final value = _picked[key] ?? '';
    return InkWell(
      borderRadius: BorderRadius.circular(14),
      onTap: () async {
        final now = DateTime.tryParse(value) ?? DateTime.now();
        final d = await showDatePicker(
          context: context,
          firstDate: first,
          lastDate: last,
          initialDate: now.isBefore(first) ? first : (now.isAfter(last) ? last : now),
        );
        if (d != null && mounted) setState(() => _picked[key] = isoDate(d));
      },
      child: InputDecorator(
        isEmpty: value.isEmpty,
        decoration: InputDecoration(
          labelText: label,
          errorText: _bad(key),
          suffixIcon: optional && value.isNotEmpty
              ? IconButton(
                  tooltip: _ur ? 'تاریخ ہٹائیں' : 'Clear date',
                  icon: const Icon(Icons.close, size: 18),
                  onPressed: () => setState(() => _picked[key] = ''),
                )
              : const Icon(Icons.calendar_today_outlined, size: 18),
        ),
        child: value.isEmpty ? null : Text(ltr(value)),
      ),
    );
  }

  /// A day and a time, kept as '2026-12-31 14:30'.
  Widget dateTime(String key, String label, {required DateTime first, required DateTime last, bool optional = false}) => FormField<String>(
        key: ValueKey('time-$key'),
        validator: (_) => optional || value(key).isNotEmpty ? null : (_ur ? 'تاریخ اور وقت منتخب کریں' : 'Please choose a date and time'),
        builder: (field) {
          final v = value(key);
          return InkWell(
            borderRadius: BorderRadius.circular(14),
            onTap: () async {
              final d = await pickDateTime(context, start: DateTime.tryParse(v) ?? pakistanNow(), first: first, last: last);
              if (d != null && mounted) set(key, d);
            },
            child: InputDecorator(
              isEmpty: v.isEmpty,
              decoration: InputDecoration(
                labelText: label,
                errorText: field.errorText,
                suffixIcon: optional && v.isNotEmpty
                    ? IconButton(tooltip: _ur ? 'وقت ہٹائیں' : 'Clear time', icon: const Icon(Icons.close, size: 18), onPressed: () => set(key, ''))
                    : const Icon(Icons.schedule_rounded, size: 18),
              ),
              child: v.isEmpty ? null : Text(dayTime(v, _ur)),
            ),
          );
        },
      );

  Widget toggle(String key, String label) => SwitchListTile(
        contentPadding: EdgeInsets.zero,
        title: Text(label),
        activeThumbColor: disAccent(context),
        value: _picked[key] == '1',
        onChanged: (v) => setState(() => _picked[key] = v ? '1' : '0'),
      );

  /// A box that must be ticked before the form can be sent.
  Widget mustTick(String key, String label) => FormField<bool>(
        key: ValueKey('tick-$key'),
        validator: (_) => _picked[key] == '1' ? null : (_ur ? 'آگے بڑھنے کے لیے یہاں نشان لگائیں' : 'Please tick this to go on'),
        builder: (field) => CheckboxListTile(
          contentPadding: EdgeInsets.zero,
          controlAffinity: ListTileControlAffinity.leading,
          activeColor: disAccent(context),
          title: Text(label, style: const TextStyle(fontSize: 14.5, height: 1.4)),
          subtitle: field.errorText == null ? null : Text(field.errorText!, style: TextStyle(color: Theme.of(context).colorScheme.error)),
          value: _picked[key] == '1',
          onChanged: (v) {
            setState(() => _picked[key] = v == true ? '1' : '');
            field.didChange(v);
          },
        ),
      );

  Widget hours() => HoursField(controller: _controller('hours'), isUr: _ur);

  Widget uses() {
    final set = (_picked['uses'] ?? '').split(',').where((s) => s.isNotEmpty).toSet();
    return UsesPicker(selected: set, isUr: _ur, onChanged: () => setState(() => _picked['uses'] = set.join(',')));
  }

  List<String> _split(String key, String by) => value(key).split(by).where((s) => s.isNotEmpty).toList();

  bool get hasPhotos => value('keep').isNotEmpty || value('photos').isNotEmpty;

  /// Several pictures: 'keep' holds the names already on the server, 'photos' the new files. [saved] draws one from the server.
  Widget photos({required int max, required Widget Function(String file) saved}) {
    final keep = _split('keep', ',');
    final added = _split('photos', '\n');
    Future<void> take(ImageSource source) async {
      // larger than a shop photo: small print must stay readable
      final x = await ImagePicker().pickImage(source: source, maxWidth: 2200, maxHeight: 3000, imageQuality: 82);
      if (x != null && mounted) set('photos', [...added, x.path].join('\n'));
    }

    Widget thumb(Widget image, VoidCallback remove) => Column(
          children: [
            ClipRRect(borderRadius: BorderRadius.circular(10), child: image),
            TextButton(onPressed: remove, child: Text(_ur ? 'ہٹائیں' : 'Remove')),
          ],
        );
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (keep.length + added.length < max)
          _photoButtons(take)
        else
          Text(_ur ? 'زیادہ سے زیادہ $max تصویریں لگ چکی ہیں۔' : 'You have added $max pictures, the most allowed.'),
        if (hasPhotos)
          Padding(
            padding: const EdgeInsets.only(top: 12),
            child: Wrap(
              spacing: 12,
              children: [
                for (final f in keep) thumb(saved(f), () => set('keep', ([...keep]..remove(f)).join(','))),
                for (final p in added)
                  thumb(Image.file(File(p), width: 84, height: 84, fit: BoxFit.cover), () => set('photos', ([...added]..remove(p)).join('\n'))),
              ],
            ),
          ),
      ],
    );
  }

  Widget photo() {
    Future<void> take(ImageSource source) async {
      final x = await ImagePicker().pickImage(source: source, maxWidth: 1600, imageQuality: 80);
      if (x != null && mounted) setState(() => _picked['photo'] = x.path);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _photoButtons(take),
        if ((_picked['photo'] ?? '').isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: _done(_ur ? 'تصویر شامل ہو گئی' : 'Photo added'),
          ),
      ],
    );
  }

  Widget _photoButtons(void Function(ImageSource) take) => Row(
          children: [
            Expanded(
              child: OutlinedButton.icon(
                onPressed: () => take(ImageSource.camera),
                icon: const Icon(Icons.camera_alt_outlined, size: 18),
                label: Text(_ur ? 'کیمرہ' : 'Camera'),
              ),
            ),
            const SizedBox(width: 8),
            Expanded(
              child: OutlinedButton.icon(
                onPressed: () => take(ImageSource.gallery),
                icon: const Icon(Icons.photo_library_outlined, size: 18),
                label: Text(_ur ? 'گیلری' : 'Gallery'),
              ),
            ),
          ],
        );

  Widget _done(String text) => Row(
        children: [
          Icon(Icons.check_circle_rounded, size: 18, color: disAccent(context)),
          const SizedBox(width: 6),
          Text(text, style: TextStyle(color: disAccent(context), fontWeight: FontWeight.w600)),
        ],
      );

  /// Saves the shop's place on the map from where the person stands.
  Widget location() => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          OutlinedButton.icon(
            onPressed: _locating ? null : _locate,
            icon: const Icon(Icons.my_location_rounded, size: 18),
            label: Text(_ur ? 'نقشے پر جگہ شامل کریں (اختیاری)' : 'Add its place on the map (optional)'),
          ),
          if ((_picked['lat'] ?? '').isNotEmpty) _done(_ur ? 'جگہ شامل ہو گئی' : 'Place added'),
        ],
      );

  Future<void> _locate() async {
    setState(() => _locating = true);
    try {
      var perm = await Geolocator.checkPermission();
      if (perm == LocationPermission.denied) perm = await Geolocator.requestPermission();
      if (perm == LocationPermission.denied || perm == LocationPermission.deniedForever) {
        throw const PermissionDeniedException('');
      }
      final p = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 15)),
      );
      _picked['lat'] = p.latitude.toStringAsFixed(6);
      _picked['lng'] = p.longitude.toStringAsFixed(6);
      _error = null;
    } catch (_) {
      _error = _ur ? 'مقام نہیں مل سکا۔ فون کی لوکیشن آن کر کے دوبارہ کوشش کریں۔' : 'Could not get your location. Turn on location and try again.';
    }
    if (mounted) setState(() => _locating = false);
  }

  /// Marks the wrong fields and brings the first into view; false when there are any.
  bool _check() {
    final wrong = _form.currentState!.validateGranularly();
    if (wrong.isNotEmpty) Scrollable.ensureVisible(wrong.first.context, alignment: 0.2, duration: const Duration(milliseconds: 250));
    return wrong.isEmpty;
  }

  Future<void> _send() async {
    FocusScope.of(context).unfocus();
    _badKey = null;
    if (!_check()) {
      setState(() => _error = _ur ? 'سرخ نشان والے خانے درست کریں۔' : 'Please correct the fields marked in red.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.send({..._picked, for (final e in _ctrl.entries) e.key: e.value.text.trim()});
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) {
        setState(() {
          _busy = false;
          _error = e.toString();
          _badKey = e is ApiException ? e.data['field']?.toString() : null;
          _badText = _error;
        });
        _check();
      }
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: Text(widget.title, style: const TextStyle(fontWeight: FontWeight.w800))),
        body: Column(
          children: [
            Expanded(
              child: Form(
                key: _form,
                // Not a lazy list: every field must exist to be checked before sending.
                child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 20),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      if (widget.reason != null) ReasonBox('${_ur ? 'وجہ' : 'Reason'}: ${widget.reason}'),
                      for (final p in widget.parts(this)) Padding(padding: const EdgeInsets.only(top: 12), child: p),
                    ],
                  ),
                ),
              ),
            ),
            Material(
              color: Theme.of(context).colorScheme.surface,
              child: SafeArea(
                top: false,
                child: Padding(
                  padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (_error != null)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 8),
                          child: Semantics(
                            liveRegion: true,
                            child: Text(_error!, style: TextStyle(color: Theme.of(context).colorScheme.error, fontWeight: FontWeight.w600)),
                          ),
                        ),
                      FilledButton(
                        style: disPrimaryButton(context),
                        onPressed: _busy ? null : _send,
                        child: Text(_busy ? '…' : widget.sendLabel),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      );
}
