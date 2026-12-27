import 'package:flutter/material.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';
import '../widgets/business_card.dart';
import '../widgets/details_fields.dart';
import '../widgets/entry_form.dart';
import '../widgets/posts_tab.dart';

/// Businesses without an owner that a helper or admin calls or visits.
class CheckScreen extends StatefulWidget {
  final DisApiClient api;
  final List<Map<String, dynamic>> categories;
  final bool isUr;
  final bool isAdmin;
  const CheckScreen({super.key, required this.api, required this.categories, required this.isUr, required this.isAdmin});

  @override
  State<CheckScreen> createState() => _CheckScreenState();
}

class _CheckScreenState extends State<CheckScreen> {
  final _changed = ValueNotifier(0);

  @override
  void dispose() {
    _changed.dispose();
    super.dispose();
  }

  /// Runs, says how it went and loads the list again.
  Future<void> _then(Future<String?> Function() action) async {
    String? text;
    try {
      text = await action();
      if (text == null) return;
    } catch (e) {
      text = '$e';
    }
    if (!mounted) return;
    ScaffoldMessenger.of(context)
      ..clearSnackBars()
      ..showSnackBar(SnackBar(content: Text(text)));
    _changed.value++;
  }

  /// The last ten digits: "0300-1234567" and "+92 300 1234567" are one number.
  String _digits(Object? phone) {
    final d = '${phone ?? ''}'.replaceAll(RegExp(r'\D'), '');
    return d.length > 10 ? d.substring(d.length - 10) : d;
  }

  Future<String?> _check(int id) async {
    final ur = widget.isUr;
    final saved = await widget.api.businessForm(id);
    final b = Map<String, dynamic>.from(saved['item'] as Map);
    if (!mounted) return null;
    ScaffoldMessenger.of(context).clearSnackBars();
    var phoneWaits = false;
    final done = await Navigator.of(context).push<bool>(MaterialPageRoute(
      builder: (_) => EntryForm(
        title: '${b['name']}',
        sendLabel: ur ? 'تفصیلات محفوظ کریں' : 'Save details',
        isUr: ur,
        initial: {
          for (final k in ['phone', 'address', 'hours']) k: '${b[k] ?? ''}',
          ...detailsInitial(saved, '${b['category']}'),
        },
        parts: (f) => [
          Text(
            ur
                ? 'صرف وہی لکھیں جو وہ بتائیں۔ جو معلوم نہ ہو وہ خانہ خالی چھوڑ دیں۔ اندازہ کبھی نہ لگائیں۔'
                : 'Write only what they tell you. Leave a box empty when you do not know. Never guess.',
          ),
          DetailsFields(
            form: f,
            api: widget.api,
            category: '${b['category']}',
            fields: saved['fields'] as List?,
            isUr: ur,
            help: ur ? 'لوگ سب سے پہلے یہی دیکھتے ہیں۔ لہر بھی انہی سے جواب دیتی ہے۔' : 'Visitors see these first. Lehar answers from them too.',
          ),
          FormPart(
            ur ? 'اوقاتِ کار' : 'Opening hours',
            help: ur ? 'جو دن آپ نہ لکھیں وہ بند دکھائے جاتے ہیں۔' : 'Days you leave out are shown as closed.',
            children: [f.hours()],
          ),
          FormPart(
            ur ? 'فون اور پتہ' : 'Phone and address',
            help: widget.isAdmin
                ? (ur ? 'گاہک اسی نمبر پر کال کرتے اور اسی پتے پر آتے ہیں۔' : 'Customers call this number and follow these directions.')
                : (ur ? 'نیا یا بدلا ہوا فون نمبر ہمارے ایڈمن کی منظوری کا انتظار کرتا ہے۔' : 'A new or changed phone number waits for our admin.'),
            children: [
              f.text('phone', ur ? 'فون نمبر' : 'Phone number', min: 0, max: 20, hint: '0300-1234567', keyboard: TextInputType.phone),
              f.text('address', ur ? 'پتہ' : 'Address', min: 0, max: 255),
            ],
          ),
          FormPart(
            ur ? 'آپ نے کیسے چیک کیا؟' : 'How did you check?',
            help: ur ? 'کاروبار کے صفحے پر یہ آج کی تاریخ کے ساتھ نظر آئے گا۔' : 'The page shows this with today\'s date.',
            children: [
              f.chips('how', null, {'phone': ur ? 'فون پر' : 'By phone', 'visit': ur ? 'میں خود وہاں گیا/گئی' : 'I went there'}, required: true),
            ],
          ),
        ],
        send: (v) async {
          await widget.api.checkBusiness(id, withDetails(withoutSameHours(v, b), '${b['category']}'));
          final phone = _digits(v['phone']);
          phoneWaits = !widget.isAdmin && phone.isNotEmpty && phone != _digits(b['phone']);
        },
      ),
    ));
    if (done != true) return null;
    return phoneWaits
        ? (ur ? 'محفوظ ہو گیا۔ فون نمبر ہمارے ایڈمن کی منظوری کا منتظر ہے۔' : 'Saved. The phone number waits for our admin.')
        : (ur ? 'محفوظ ہو گیا۔ شکریہ!' : 'Saved. Thank you!');
  }

  Widget _card(Map<String, dynamic> b) {
    final ur = widget.isUr;
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, height: 1.45);
    final phone = '${b['phone'] ?? ''}';
    final style = disCategoryStyle('${b['category']}');
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Icon(style.icon, color: style.fg, size: 22),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${b['name']}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15.5)),
                      Text(
                        [
                          b['category_label'],
                          if ('${b['area'] ?? ''}'.isNotEmpty) b['area'],
                          phone.isEmpty ? (ur ? 'فون نہیں، جانا ہو گا' : 'No phone, visit needed') : ltr(phone),
                        ].join(' · '),
                        style: muted,
                      ),
                      if (b['checked'] != null) Text('${b['checked']}', style: muted),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            Wrap(
              spacing: 8,
              children: [
                FilledButton(
                  style: disPrimaryButton(context),
                  onPressed: () => _then(() => _check(b['id'] as int)),
                  child: Text(ur ? 'تفصیلات لکھیں' : 'Enter details'),
                ),
                if (phone.isNotEmpty)
                  OutlinedButton.icon(
                    onPressed: () => DisLauncher.call(phone),
                    icon: const Icon(Icons.call_rounded, size: 18),
                    label: Text(ur ? 'کال کریں' : 'Call'),
                  ),
                TextButton(
                  onPressed: () => _then(() async {
                    await widget.api.checkLater(b['id'] as int);
                    return ur ? '7 دن کے لیے فہرست کے آخر میں بھیج دیا گیا۔' : 'Moved to the end of the list for 7 days.';
                  }),
                  child: Text(ur ? 'جواب نہیں ملا، بعد میں' : 'No answer, later'),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    return Scaffold(
      appBar: AppBar(title: Text(ur ? 'چیک کرنے والے کاروبار' : 'Businesses to check', style: const TextStyle(fontWeight: FontWeight.w800))),
      body: PostsTab(
        isUr: ur,
        refresh: _changed,
        load: (filter) async {
          final res = await widget.api.toCheck(filter);
          final counts = Map<String, dynamic>.from(res['counts'] as Map? ?? {});
          return {...res, 'counts': {...counts, 'all': counts['never']}};
        },
        cacheKey: 'to_check',
        stillLive: (_) => true,
        card: _card,
        icon: Icons.fact_check_outlined,
        none: ur ? 'یہاں کچھ نہیں۔' : 'Nothing here.',
        noMatch: ur ? 'یہاں کچھ نہیں۔' : 'Nothing here.',
        seeAll: ur ? 'فلٹر ہٹائیں' : 'Clear filters',
        savedNote: ur ? 'انٹرنیٹ نہیں ہے۔ یہ پہلے سے محفوظ فہرست ہے۔' : 'No internet. This list was saved earlier.',
        drops: [
          (
            'category',
            ur ? 'تمام زمرے' : 'All categories',
            {for (final c in widget.categories) '${c['slug']}': ur && '${c['name_ur'] ?? ''}'.isNotEmpty ? '${c['name_ur']}' : '${c['name_en']}'},
          ),
          ('area', ur ? 'تمام علاقے' : 'All areas', null),
        ],
        tabs: {
          '': ur ? 'کبھی چیک نہیں ہوئے' : 'Never checked',
          'old': ur ? 'چھ ماہ سے پہلے چیک ہوئے' : 'Checked over 6 months ago',
          'mine': ur ? 'میرے چیک کیے ہوئے' : 'Done by me',
        },
      ),
    );
  }
}
