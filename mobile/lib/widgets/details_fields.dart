import 'package:flutter/material.dart';
import '../services/api_client.dart';
import 'entry_form.dart';

List<Map<String, dynamic>> _maps(Object? list) => [for (final e in list as List? ?? const []) Map<String, dynamic>.from(e as Map)];

/// First values of an edit form: what is saved now, and the version that lets the server refuse an old open form.
Map<String, String> detailsInitial(Map<String, dynamic> saved, String category) => {
      'version': '${saved['version'] ?? ''}',
      for (final f in _maps(saved['fields']))
        for (final v in f['values'] as List? ?? const [])
          if (f['type'] == 'ticks') 'd_${f['field']}-$v': '1' else 'd_${f['field']}': '$v',
    };

/// 'details' holds the category whose boxes were shown. Without them nothing is sent, so saved details are never wiped by mistake.
Map<String, String> withDetails(Map<String, String> v, [String? category]) => (v['details'] ?? '').isNotEmpty && v['details'] == (category ?? v['category'])
    ? {...v, 'details': '1'}
    : ({...v}..removeWhere((k, _) => k == 'details' || k.startsWith('d_')));

/// Hours are sent only when changed: some old ones are text our rows cannot rewrite.
Map<String, String> withoutSameHours(Map<String, String> v, Map<String, dynamic>? old) =>
    old != null && v['hours'] == '${old['hours'] ?? ''}' ? ({...v}..remove('hours')) : v;

/// The detail boxes of one category, drawn from the server's list, so a new detail needs no new app.
class DetailsFields extends StatefulWidget {
  final EntryFormState form;
  final DisApiClient api;
  final String category;
  final bool isUr;
  final String? help;

  /// The boxes when they are already loaded.
  final List? fields;
  const DetailsFields({super.key, required this.form, required this.api, required this.category, required this.isUr, this.help, this.fields});

  @override
  State<DetailsFields> createState() => _DetailsFieldsState();
}

class _DetailsFieldsState extends State<DetailsFields> {
  List<Map<String, dynamic>>? _fields;
  bool _failed = false;

  @override
  void initState() {
    super.initState();
    if (widget.fields == null) {
      _load();
    } else {
      _fields = _maps(widget.fields);
      WidgetsBinding.instance.addPostFrameCallback((_) => _ready());
    }
  }

  @override
  void didUpdateWidget(DetailsFields old) {
    super.didUpdateWidget(old);
    if (old.category != widget.category) _load();
  }

  void _ready() {
    if (mounted) widget.form.set('details', widget.category);
  }

  Future<void> _load() async {
    final category = widget.category;
    _fields = null;
    _failed = false;
    try {
      final got = await widget.api.detailFields(category);
      if (!mounted || category != widget.category) return;
      setState(() => _fields = _maps(got));
      _ready();
    } catch (_) {
      if (mounted && category == widget.category) setState(() => _failed = true);
    }
  }

  Widget? _box(Map<String, dynamic> f) {
    final form = widget.form;
    final name = 'd_${f['field']}';
    final label = '${f['label']}';
    final options = {for (final o in _maps(f['options'])) '${o['value']}': '${o['label']}'};
    final now = DateTime.now();
    return switch (f['type']) {
      'ticks' => form.chips(name, label, options, many: true),
      'choice' => form.chips(name, label, options),
      'money' || 'count' => form.text(name, label, min: 0, max: 20, keyboard: TextInputType.number),
      'text' => form.text(name, label, min: 0, max: 100),
      'phone' => form.text(name, label, min: 0, max: 20, hint: '0300-1234567', keyboard: TextInputType.phone),
      'date' => form.date(name, label, first: DateTime(now.year, now.month, now.day), last: DateTime(now.year + 2, now.month, now.day), optional: true),
      _ => null, // a kind added after this app was made
    };
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final fields = _fields;
    if (fields != null && fields.isEmpty) return const SizedBox.shrink();
    return FormPart(
      ur ? 'کام کی باتیں' : 'Good to know',
      help: widget.help ??
          (ur
              ? 'یہ لازمی نہیں۔ لوگ سب سے پہلے یہی دیکھتے ہیں اور لہر انہی سے جواب دیتی ہے۔ جس بات کا یقین نہ ہو اسے چھوڑ دیں۔'
              : 'Optional. Visitors see these first, and Lehar answers from them. Leave out what you are not sure about.'),
      children: [
        if (_failed)
          OutlinedButton.icon(
            onPressed: () => setState(_load),
            icon: const Icon(Icons.refresh_rounded, size: 18),
            label: Text(ur ? 'یہ خانے نہیں کھل سکے۔ دوبارہ کوشش کریں' : 'Could not load these boxes. Try again'),
          )
        else if (fields == null)
          const Center(child: CircularProgressIndicator())
        else
          for (final f in fields) ?_box(f),
      ],
    );
  }
}
