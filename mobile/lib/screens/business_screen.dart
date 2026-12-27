import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../config.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';
import '../widgets/business_card.dart';
import '../widgets/entry_form.dart';
import '../widgets/hours_field.dart';

/// The website's icon names; a new one falls back to a plain sign.
IconData _icon(Object? name) => switch (name) {
      'stethoscope' => Icons.medical_services_outlined,
      'utensils' => Icons.restaurant_rounded,
      'check' => Icons.check_rounded,
      'user' => Icons.person_outline_rounded,
      'users' => Icons.groups_outlined,
      'banknote' => Icons.payments_outlined,
      'graduation-cap' => Icons.school_outlined,
      'phone' => Icons.phone_outlined,
      'calendar' => Icons.calendar_today_outlined,
      _ => Icons.info_outline_rounded,
    };

/// Everything we know about one business.
class BusinessScreen extends StatefulWidget {
  /// The business as a list showed it; the page asks the server for the latest.
  final Map<String, dynamic> item;
  final DisApiClient api;
  final bool isUr;
  const BusinessScreen({super.key, required this.item, required this.api, required this.isUr});

  @override
  State<BusinessScreen> createState() => _BusinessScreenState();
}

class _BusinessScreenState extends State<BusinessScreen> {
  // "open now" may be hours old here
  late Map<String, dynamic> _b = {...widget.item, 'open': null};

  DisApiClient get api => widget.api;
  bool get isUr => widget.isUr;
  int get _id => (_b['id'] as num?)?.toInt() ?? 0;
  String _s(String key) => '${_b[key] ?? ''}';

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (_id == 0) return;
    try {
      final fresh = await api.listing(_id);
      if (mounted) setState(() => _b = {...fresh, 'sponsored': widget.item['sponsored'], 'distance_km': widget.item['distance_km']});
    } catch (_) {
      // without internet the page shows what the list already had
    }
  }

  void _tap(Future<void> Function() go) {
    api.recordListingClick(_id);
    go();
  }

  Widget _row(IconData icon, String label, String text, {VoidCallback? onTap}) {
    final theme = Theme.of(context);
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 19, color: theme.colorScheme.onSurfaceVariant),
        const SizedBox(width: 12),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant)),
              onTap == null
                  ? Text(text, style: const TextStyle(fontWeight: FontWeight.w600, height: 1.45))
                  : InkWell(
                      onTap: onTap,
                      child: Padding(
                        padding: const EdgeInsets.symmetric(vertical: 8),
                        child: Text(text, style: TextStyle(fontWeight: FontWeight.w700, color: disAccent(context))),
                      ),
                    ),
            ],
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    final ur = isUr;
    final theme = Theme.of(context);
    final dark = theme.brightness == Brightness.dark;
    final style = disCategoryStyle(_s('category'));
    final phone = _s('phone');
    final hours = _s('hours');
    final address = [_s('address'), _s('area')].where((p) => p.isNotEmpty).join(ur ? '، ' : ', ');
    final lat = _b['lat'] as num?, lng = _b['lng'] as num?;
    final photos = (_b['photos'] as List? ?? []).cast<String>();
    final rows = [for (final r in _b['details'] as List? ?? const []) r as Map];
    final share = AppConfig.sitePage('business.php', ur: ur).replace(queryParameters: {'id': '$_id'});
    final missing = hours.isEmpty && rows.isEmpty
        ? (ur ? 'ہمیں ابھی اوقات اور دوسری تفصیلات معلوم نہیں۔' : 'We do not know the hours or other details yet.')
        : hours.isEmpty
            ? (ur ? 'ہمیں ابھی کھلنے کے اوقات معلوم نہیں۔' : 'We do not know the opening hours yet.')
            : '';
    final checked = _b['checked'] == null
        ? null
        : Row(
            children: [
              Icon(_b['checked_old'] == true ? Icons.schedule_rounded : Icons.check_circle_outline_rounded, size: 17, color: theme.colorScheme.onSurfaceVariant),
              const SizedBox(width: 6),
              Expanded(child: Text(_s('checked'), style: theme.textTheme.bodySmall)),
            ],
          );

    return Scaffold(
      appBar: AppBar(
        title: Text(_s('category_label'), style: const TextStyle(fontWeight: FontWeight.w800)),
        actions: [
          IconButton(
            tooltip: ur ? 'واٹس ایپ پر شیئر کریں' : 'Share on WhatsApp',
            icon: const Icon(Icons.share_outlined),
            onPressed: () => launchUrl(
              Uri.https('wa.me', '/', {'text': '${_s('name')}\n${phone.isEmpty ? '' : '$phone\n'}$share'}),
              mode: LaunchMode.externalApplication,
            ),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 48,
                height: 48,
                decoration: BoxDecoration(color: dark ? style.fg.withValues(alpha: 0.16) : style.bg, borderRadius: BorderRadius.circular(14)),
                child: Icon(style.icon, color: style.fg, size: 24),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(_s('name'), style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
                    const SizedBox(height: 4),
                    Wrap(
                      spacing: 8,
                      runSpacing: 4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        if (_b['sponsored'] == true) SponsoredTag(isUr: ur),
                        if (_s('area').isNotEmpty) Text(_s('area'), style: theme.textTheme.bodySmall),
                        if (_b['open'] is bool) OpenTag(_b['open'], isUr: ur),
                        if (_b['verified'] == true)
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              const Icon(Icons.verified_rounded, size: 15, color: DisColors.blue),
                              const SizedBox(width: 3),
                              Text(ur ? 'تصدیق شدہ' : 'Verified', style: theme.textTheme.bodySmall),
                            ],
                          ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 16),
          Wrap(
            spacing: 8,
            runSpacing: 4,
            children: [
              if (phone.isNotEmpty) ...[
                FilledButton.icon(
                  style: disPrimaryButton(context),
                  onPressed: () => _tap(() => DisLauncher.call(phone)),
                  icon: const Icon(Icons.call_rounded, size: 18),
                  label: Text('${ur ? 'کال کریں' : 'Call'} ${ltr(phone)}'),
                ),
                OutlinedButton.icon(
                  onPressed: () => _tap(() => DisLauncher.whatsapp(phone)),
                  icon: const Icon(Icons.chat_rounded, size: 18),
                  label: Text(ur ? 'واٹس ایپ' : 'WhatsApp'),
                ),
              ],
              if (lat != null && lng != null)
                OutlinedButton.icon(
                  onPressed: () => _tap(() => DisLauncher.directions(lat.toDouble(), lng.toDouble(), _s('name'))),
                  icon: const Icon(Icons.directions_rounded, size: 18),
                  label: Text(ur ? 'راستہ' : 'Directions'),
                ),
            ],
          ),
          const SizedBox(height: 12),
          if (photos.isNotEmpty) ...[
            SizedBox(
              height: 150,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                itemCount: photos.length,
                separatorBuilder: (_, _) => const SizedBox(width: 8),
                itemBuilder: (_, i) => ClipRRect(
                  borderRadius: BorderRadius.circular(14),
                  child: Image.network(
                    photos[i],
                    width: 200,
                    height: 150,
                    fit: BoxFit.cover,
                    semanticLabel: _s('name'),
                    errorBuilder: (_, _, _) => const SizedBox.shrink(),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 12),
          ],
          if (rows.isNotEmpty) ...[
            FormPart(
              ur ? 'کام کی باتیں' : 'Good to know',
              children: [
                for (final r in rows)
                  _row(_icon(r['icon']), '${r['label']}', '${r['text']}',
                      onTap: r['icon'] == 'phone' ? () => _tap(() => DisLauncher.call('${r['text']}')) : null),
                ?checked,
              ],
            ),
            const SizedBox(height: 12),
          ],
          if (hours.isNotEmpty || address.isNotEmpty)
            FormPart(
              ur ? 'رابطہ اور اوقات' : 'Contact and hours',
              children: [
                if (hours.isNotEmpty)
                  _row(Icons.schedule_rounded, ur ? 'اوقات' : 'Hours', hours.split(RegExp(r'[;,]\s*(?=[A-Za-z])')).map(ltr).join('\n')),
                if (address.isNotEmpty) _row(Icons.location_on_outlined, ur ? 'پتہ' : 'Address', address),
                if (rows.isEmpty) ?checked,
              ],
            ),
          if (missing.isNotEmpty)
            Padding(
              padding: const EdgeInsets.all(12),
              child: Text('$missing${phone.isEmpty ? '' : (ur ? ' جانے سے پہلے کال کر لیں۔' : ' Please call before you go.')}'),
            ),
          if (_s('description').isNotEmpty) Padding(padding: const EdgeInsets.all(12), child: Text(_s('description'), style: const TextStyle(height: 1.5))),
          if (_id > 0) ...[
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: TextButton.icon(
                onPressed: () => _showSuggestDialog(context, _id),
                icon: const Icon(Icons.edit_outlined, size: 16),
                label: Text(ur ? 'معلومات غلط یا نامکمل ہیں؟ درستگی تجویز کریں' : 'Wrong or missing information? Suggest a correction'),
              ),
            ),
            if (_b['has_owner'] != true)
              FormPart(
                ur ? 'کیا یہ آپ کا کاروبار ہے؟' : 'Is this your business?',
                help: ur
                    ? 'اسے مفت اپنے نام کریں اور اوقات، سہولیات اور دوسری تفصیلات خود لکھیں۔'
                    : 'Claim it free and add your hours, services and other details yourself.',
                children: [OutlinedButton(onPressed: () => _showClaimDialog(context, _id), child: Text(ur ? 'دعویٰ کریں' : 'Claim it'))],
              ),
          ],
        ],
      ),
    );
  }

  void _showSuggestDialog(BuildContext context, int id) {
    final phoneCtrl = TextEditingController();
    final hoursCtrl = TextEditingController();
    final noteCtrl = TextEditingController();
    bool closed = false;
    showDialog<void>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setD) => AlertDialog(
          title: Text(isUr ? 'تصحیح تجویز کریں' : 'Suggest an Edit'),
          scrollable: true,
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: phoneCtrl, keyboardType: TextInputType.phone, decoration: InputDecoration(labelText: isUr ? 'نیا فون نمبر' : 'New Phone', hintText: '0300-1234567')),
              const SizedBox(height: 8),
              HoursField(controller: hoursCtrl, isUr: isUr),
              const SizedBox(height: 8),
              TextField(controller: noteCtrl, decoration: InputDecoration(labelText: isUr ? 'نوٹ' : 'Note')),
              CheckboxListTile(
                contentPadding: EdgeInsets.zero,
                value: closed,
                onChanged: (v) => setD(() => closed = v ?? false),
                title: Text(isUr ? 'یہ جگہ بند ہو چکی ہے' : 'Permanently closed'),
              ),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: Text(isUr ? 'منسوخ' : 'Cancel')),
            FilledButton(
              onPressed: () async {
                try {
                  await api.suggestEdit(
                    businessId: id,
                    phone: phoneCtrl.text.trim(),
                    hours: hoursCtrl.text.trim(),
                    note: noteCtrl.text.trim(),
                    closed: closed,
                  );
                  if (ctx.mounted) Navigator.pop(ctx);
                  if (context.mounted) {
                    ScaffoldMessenger.of(context).showSnackBar(
                      SnackBar(content: Text(isUr ? 'تجویز موصول ہو گئی، شکریہ!' : 'Suggestion submitted. Thank you!')),
                    );
                  }
                } catch (e) {
                  if (context.mounted) {
                    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
                  }
                }
              },
              child: Text(isUr ? 'بھیجیں' : 'Send'),
            ),
          ],
        ),
      ),
    );
  }

  void _showClaimDialog(BuildContext context, int id) {
    if (!api.isLoggedIn) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(isUr ? 'ملکیت کے دعوے کے لیے پہلے لاگ ان کریں' : 'Please sign in from My Account to claim a business.')),
      );
      return;
    }
    final noteCtrl = TextEditingController();
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(isUr ? 'کاروبار کی ملکیت کا دعویٰ' : 'Claim this Business'),
        content: TextField(
          controller: noteCtrl,
          maxLines: 3,
          decoration: InputDecoration(
            labelText: isUr ? 'تصدیق کے لیے تفصیل (کم از کم 20 حروف)' : 'Verification details (min 20 chars)',
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: Text(isUr ? 'منسوخ' : 'Cancel')),
          FilledButton(
            onPressed: () async {
              try {
                await api.claimBusiness(id, noteCtrl.text.trim());
                if (ctx.mounted) Navigator.pop(ctx);
                if (context.mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    SnackBar(content: Text(isUr ? 'دعویٰ جمع ہو گیا' : 'Claim submitted for review!')),
                  );
                }
              } catch (e) {
                if (context.mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(e.toString())));
                }
              }
            },
            child: Text(isUr ? 'جمع کروائیں' : 'Submit'),
          ),
        ],
      ),
    );
  }
}
