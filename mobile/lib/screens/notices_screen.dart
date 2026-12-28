import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';
import '../config.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';
import '../theme/module_style.dart';
import '../widgets/business_card.dart';
import '../widgets/entry_form.dart';
import '../widgets/post_pictures.dart';
import '../widgets/posts_tab.dart';
import '../widgets/status_dot.dart';

// The same choices and rules as src/notices.php on the server.
Map<String, String> noticeTypes(bool ur) => {
      'cut': ur ? 'بجلی، گیس یا پانی' : 'Power, gas or water',
      'road': ur ? 'سڑک یا ٹریفک' : 'Road or traffic',
      'office': ur ? 'سرکاری یا دفتری' : 'Government or office',
      'event': ur ? 'تقریب' : 'Event',
      'lost': ur ? 'گمشدہ اور ملی ہوئی چیزیں' : 'Lost and found',
      'death': ur ? 'وفات یا جنازہ' : 'Death or funeral',
      'other': ur ? 'دیگر' : 'Other',
    };

/// Types that need proof; only they can be official.
const _proven = {'cut', 'road', 'office'};

/// The text of a field, or '' when it is empty. A notice from an older server has no type, area or times.
String _s(Map<String, dynamic> m, String key) => '${m[key] ?? ''}';

List<String> _photos(Map<String, dynamic> n) => (n['photos'] as List? ?? []).map((e) => '$e').toList();

(IconData, Color) noticeLook(Map<String, dynamic> n) => switch (n['type']) {
      'cut' => (Icons.bolt_rounded, DisColors.amber),
      'road' => (Icons.signpost_outlined, DisColors.amber),
      'office' => (Icons.account_balance_outlined, DisColors.orb2),
      'event' => (Icons.event_outlined, DisColors.blue),
      'lost' => (Icons.search_rounded, DisColors.blue),
      'death' => (Icons.nights_stay_outlined, DisColors.blue),
      _ => (Icons.campaign_outlined, DisColors.amber),
    };

String noticeKind(Map<String, dynamic> n, bool ur) => switch (n['lost']) {
      'lost' => ur ? 'گمشدہ' : 'Lost',
      'found' => ur ? 'ملی ہے' : 'Found',
      _ => noticeTypes(ur)[n['type']] ?? noticeTypes(ur)['other']!,
    };

/// "Tomorrow, 9am to 2pm", or the last day when it has no time.
String noticeWhen(Map<String, dynamic> n, bool ur) {
  final from = _s(n, 'starts_at'), to = _s(n, 'ends_at');
  if (from.isEmpty) return ur ? '${dayName(_s(n, 'expires_at'), ur)} تک' : 'Until ${dayName(_s(n, 'expires_at'), ur)}';
  if (to.isEmpty) return dayTime(from, ur);
  final end = from.substring(0, 10) == to.substring(0, 10) ? clockTime(to) : dayTime(to, ur);
  return ur ? '${dayTime(from, ur)} سے $end تک' : '${dayTime(from, ur)} to $end';
}

/// What the poster may move to a later time; null for a funeral or an event without an end.
String? noticeExtends(Map<String, dynamic> n) =>
    _s(n, 'ends_at').isNotEmpty ? 'ends_at' : ({'office', 'lost', 'other'}.contains(n['type']) ? 'expires_at' : null);

/// Kind, whether our team checked the source, and the marks.
Widget _by(BuildContext context, Map<String, dynamic> n, bool ur) {
  final theme = Theme.of(context);
  final muted = theme.textTheme.bodySmall?.copyWith(color: theme.colorScheme.onSurfaceVariant, fontSize: 13);
  return Wrap(
    spacing: 8,
    runSpacing: 4,
    crossAxisAlignment: WrapCrossAlignment.center,
    children: [
      Text(noticeKind(n, ur), style: muted),
      if (n['official'] == true)
        Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.check_rounded, size: 16, color: disAccent(context)),
            const SizedBox(width: 3),
            Text(ur ? 'سرکاری' : 'Official', style: TextStyle(color: disAccent(context), fontWeight: FontWeight.w700, fontSize: 13)),
          ],
        )
      else
        Text(ur ? '· ایک رکن نے بھیجا' : '· Shared by a member', style: muted),
      if (n['important'] == true) ImportantMark(ur ? 'اہم' : 'Important'),
      if (n['sponsored'] == true) SponsoredTag(isUr: ur),
    ],
  );
}

class ImportantMark extends StatelessWidget {
  final String label;
  const ImportantMark(this.label, {super.key});

  @override
  Widget build(BuildContext context) {
    final c = Theme.of(context).brightness == Brightness.dark ? const Color(0xFFFBBF24) : const Color(0xFF92400E);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 1),
      decoration: BoxDecoration(color: DisColors.amber.withValues(alpha: 0.14), borderRadius: BorderRadius.circular(6)),
      child: Text(label, style: TextStyle(color: c, fontWeight: FontWeight.w700, fontSize: 12.5)),
    );
  }
}

const _seenKey = 'dis_seen_notices';

/// What has popped up on this phone: notice ids, and blood request ids with a 'b' before them.
Future<List<String>> popupSeen() async => (await SharedPreferences.getInstance()).getStringList(_seenKey) ?? const [];

/// Remembers on this phone only that these were shown.
Future<void> savePopupSeen(Iterable<String> ids) async {
  final all = {...await popupSeen(), ...ids}.toList();
  await (await SharedPreferences.getInstance()).setStringList(_seenKey, all.sublist(all.length > 200 ? all.length - 200 : 0));
}

/// Opens a notice's page; it will not pop up afterwards.
void openNotice(BuildContext context, Map<String, dynamic> n, DisApiClient api, bool ur) {
  savePopupSeen(['${n['id']}']).ignore();
  Navigator.of(context).push(MaterialPageRoute(builder: (_) => NoticeScreen(notice: n, api: api, isUr: ur)));
}

/// Shows the newest important notice this phone has not shown yet, once. All waiting ones then count as shown.
/// Without internet nothing appears: old news could be wrong.
Future<void> showImportantNotice(
  BuildContext context, {
  required DisApiClient api,
  required bool Function() isUr,
  required bool Function() free,
  required VoidCallback onPost,
}) async {
  try {
    final res = await api.notices({'tab': 'important'});
    final seen = await popupSeen();
    final fresh = [
      for (final e in res['items'] as List? ?? []) Map<String, dynamic>.from(e as Map),
    ].where((n) => n['important'] == true && !seen.contains('${n['id']}') && !StatusDot.expired(n)).toList();
    if (fresh.isEmpty || !free() || !context.mounted) return;
    await savePopupSeen(fresh.map((n) => '${n['id']}'));
    if (!free() || !context.mounted) return;
    final n = fresh.first;
    final ur = isUr();
    final go = await showDialog<String>(context: context, builder: (c) => PopupCard(
        isUr: ur,
        mark: ur ? 'اہم اعلان' : 'Important notice',
        title: _s(n, 'title'),
        when: [noticeWhen(n, ur), if (_s(n, 'area').isNotEmpty) _s(n, 'area')].join(' · '),
        body: [Text(_s(n, 'body'), maxLines: 5, overflow: TextOverflow.ellipsis), const SizedBox(height: 10), _by(c, {...n, 'important': false}, ur)],
        seeAll: fresh.length > 1 ? (ur ? 'تمام اہم اعلانات دیکھیں (${fresh.length})' : 'See all important notices (${fresh.length})') : null,
        see: ur ? 'اعلان دیکھیں' : 'See notice',
      ),
    );
    if (go == null || !context.mounted) return;
    if (go == 'one') return openNotice(context, n, api, ur);
    Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => Scaffold(
        appBar: AppBar(title: Text(ur ? 'اعلانات' : 'Notices', style: const TextStyle(fontWeight: FontWeight.w800))),
        body: NoticesTab(api: api, isUr: ur, onPost: onPost, firstTab: 'important'),
      ),
    ));
  } catch (_) {
    // no internet, or nothing can be remembered: better no popup than one every time
  }
}

/// The popup for a notice or a blood request; closes with 'one', 'all' or nothing.
class PopupCard extends StatelessWidget {
  final bool isUr;
  final String mark, title, when, see;
  final String? seeAll;
  final Widget? badge;
  final List<Widget> body;
  const PopupCard({super.key, required this.isUr, required this.mark, this.badge, required this.title, required this.when, required this.body, this.seeAll, required this.see});

  @override
  Widget build(BuildContext context) => AlertDialog(
        scrollable: true,
        backgroundColor: Theme.of(context).cardTheme.color,
        surfaceTintColor: Colors.transparent,
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            ImportantMark(mark),
            const SizedBox(height: 12),
            if (badge != null) ...[badge!, const SizedBox(height: 10)],
            Text(title, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
            const SizedBox(height: 4),
            Text(when, style: const TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: 8),
            ...body,
            if (seeAll != null)
              TextButton(
                style: TextButton.styleFrom(padding: EdgeInsets.zero, foregroundColor: disAccent(context)),
                onPressed: () => Navigator.pop(context, 'all'),
                child: Text(seeAll!),
              ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: Text(isUr ? 'بند کریں' : 'Close')),
          FilledButton(style: disPrimaryButton(context), onPressed: () => Navigator.pop(context, 'one'), child: Text(see)),
        ],
      );
}

/// One notice in a list; opens its page.
class NoticeCard extends StatelessWidget {
  final Map<String, dynamic> notice;
  final DisApiClient api;
  final bool isUr;
  const NoticeCard({super.key, required this.notice, required this.api, required this.isUr});

  @override
  Widget build(BuildContext context) {
    final ur = isUr;
    final (icon, color) = noticeLook(notice);
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: () => openNotice(context, notice, api, ur),
        child: Padding(
          padding: const EdgeInsets.all(15),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 44,
                height: 44,
                decoration: BoxDecoration(color: color.withValues(alpha: 0.13), borderRadius: BorderRadius.circular(12)),
                child: Icon(icon, size: 22, color: color),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(_s(notice, 'title'), style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800)),
                    const SizedBox(height: 3),
                    _by(context, notice, ur),
                    const SizedBox(height: 6),
                    Wrap(
                      spacing: 14,
                      runSpacing: 2,
                      children: [
                        Text(noticeWhen(notice, ur)),
                        if (_s(notice, 'area').isNotEmpty) Text(_s(notice, 'area')),
                        if (_photos(notice).isNotEmpty) Text(ur ? 'تصویر موجود ہے' : 'Has a picture'),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Everything about one notice.
class NoticeScreen extends StatelessWidget {
  final Map<String, dynamic> notice;
  final DisApiClient api;
  final bool isUr;
  const NoticeScreen({super.key, required this.notice, required this.api, required this.isUr});

  @override
  Widget build(BuildContext context) {
    final ur = isUr;
    final n = notice;
    final theme = Theme.of(context);
    final muted = theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurfaceVariant);
    final photos = _photos(n);
    final title = Text(ur ? 'اعلان' : 'Notice', style: const TextStyle(fontWeight: FontWeight.w800));
    if (StatusDot.expired(n)) { // an answer from Lehar or a saved list can be older than the notice's end
      return Scaffold(appBar: AppBar(title: title), body: Center(child: Text(ur ? 'یہ اعلان ختم ہو چکا ہے' : 'This notice has ended')));
    }
    final link = AppConfig.sitePage('notice.php', ur: ur).replace(queryParameters: {'id': '${n['id']}'});
    final text = [_s(n, 'title'), noticeWhen(n, ur), _s(n, 'area'), '$link'].where((s) => s.isNotEmpty).join('\n');
    return Scaffold(
      appBar: AppBar(
        title: title,
        actions: [
          IconButton(
            tooltip: ur ? 'واٹس ایپ پر شیئر کریں' : 'Share on WhatsApp',
            icon: const Icon(Icons.share_outlined),
            onPressed: () => launchUrl(Uri.https('wa.me', '/', {'text': text}), mode: LaunchMode.externalApplication),
          ),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 4, 16, 28),
        children: [
          Text(_s(n, 'title'), style: theme.textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w800)),
          const SizedBox(height: 6),
          _by(context, n, ur),
          const SizedBox(height: 12),
          FormPart(
            ur ? 'کب اور کہاں' : 'When and where',
            children: [
              Text(noticeWhen(n, ur), style: const TextStyle(fontWeight: FontWeight.w700)),
              if (_s(n, 'place').isNotEmpty || _s(n, 'area').isNotEmpty) Text([_s(n, 'place'), _s(n, 'area')].where((s) => s.isNotEmpty).join('\n')),
              if (_s(n, 'phone').isNotEmpty)
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    onPressed: () => DisLauncher.call(_s(n, 'phone')),
                    icon: const Icon(Icons.call_rounded, size: 18),
                    label: Text('${ur ? 'کال کریں' : 'Call'} ${ltr(n['phone'])}'),
                  ),
                ),
              if (_s(n, 'whatsapp').isNotEmpty)
                SizedBox(
                  width: double.infinity,
                  child: OutlinedButton.icon(
                    onPressed: () => DisLauncher.whatsapp(_s(n, 'whatsapp')),
                    icon: const Icon(Icons.chat_outlined, size: 18),
                    label: Text(ur ? 'واٹس ایپ' : 'WhatsApp'),
                  ),
                ),
            ],
          ),
          if (n['official'] != true && _proven.contains(n['type'])) ...[
            const SizedBox(height: 12),
            Container(
              padding: const EdgeInsets.all(14),
              decoration: BoxDecoration(color: DisColors.amber.withValues(alpha: theme.brightness == Brightness.dark ? 0.16 : 0.1), borderRadius: BorderRadius.circular(14)),
              child: Text(
                ur ? 'یہ ایک رکن نے بھیجا ہے۔ ہماری ٹیم نے دفتر سے اس کی تصدیق نہیں کی۔' : 'A member shared this. Our team has not confirmed it with the office.',
                style: const TextStyle(height: 1.45),
              ),
            ),
          ],
          const SizedBox(height: 12),
          FormPart(
            ur ? 'تفصیل' : 'Details',
            children: [
              Text(_s(n, 'body'), style: const TextStyle(height: 1.5)),
              if (_s(n, 'poster').isNotEmpty) Text('${ur ? 'پوسٹ کرنے والے' : 'Posted by'}: ${_s(n, 'poster')}', style: muted),
            ],
          ),
          if (photos.isNotEmpty || _s(n, 'source').isNotEmpty) ...[
            const SizedBox(height: 12),
            FormPart(
              photos.isEmpty ? (ur ? 'ماخذ' : 'Source') : (ur ? 'تصویریں' : 'Pictures'),
              children: [
                ...postPictures(context, api, photos, ur),
                if (_s(n, 'source').isNotEmpty) Text(photos.isEmpty ? _s(n, 'source') : '${ur ? 'ماخذ' : 'From'}: ${_s(n, 'source')}', style: muted),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// The submenu of the Notices module.
Map<String, String> _noticeMenu(bool ur) => {
      '': ur ? 'سب' : 'All',
      'cut': ur ? 'بجلی، گیس، پانی' : 'Power, gas, water',
      'event': ur ? 'تقریبات' : 'Events',
      'lost': ur ? 'گمشدہ اور ملی ہوئی' : 'Lost and found',
      'death': ur ? 'وفات' : 'Funerals',
      'road': ur ? 'سڑک' : 'Road',
      'office': ur ? 'دفتر' : 'Office',
      'other': ur ? 'دیگر' : 'Other',
    };

class NoticesTab extends StatelessWidget {
  final DisApiClient api;
  final bool isUr;
  final VoidCallback onPost;
  final String firstTab;
  const NoticesTab({super.key, required this.api, required this.isUr, required this.onPost, this.firstTab = ''});

  @override
  Widget build(BuildContext context) {
    final ur = isUr;
    final module = ModuleScope.of(context) != null;
    return PostsTab(
      isUr: ur,
      onPost: onPost,
      load: api.notices,
      cacheKey: 'notices',
      stillLive: (n) => !StatusDot.expired(n),
      card: (n) => NoticeCard(notice: n, api: api, isUr: ur),
      firstTab: firstTab,
      icon: Icons.campaign_outlined,
      postLabel: ur ? 'اعلان کریں' : 'Post a notice',
      searchHint: ur ? 'اعلانات تلاش کریں' : 'Search notices',
      none: ur ? 'اس وقت کوئی اعلان موجود نہیں۔' : 'No notices right now.',
      noMatch: ur ? 'اس وقت ایسا کوئی اعلان موجود نہیں۔' : 'No live notice matches that right now.',
      seeAll: ur ? 'تمام اعلانات دیکھیں' : 'See all notices',
      savedNote: ur ? 'انٹرنیٹ نہیں ہے۔ یہ پہلے سے محفوظ اعلانات ہیں۔' : 'No internet. These notices were saved earlier.',
      drops: [
        if (!module) ('type', ur ? 'تمام اقسام' : 'All types', noticeTypes(ur)),
        ('area', ur ? 'تمام علاقے' : 'All areas', null),
      ],
      tabKey: module ? 'type' : 'tab',
      switches: module ? {'soon': ur ? 'آج اور کل' : 'Today and tomorrow', 'official': ur ? 'سرکاری' : 'Official'} : const {},
      tabs: module ? _noticeMenu(ur) : {
        if (firstTab == 'important') 'important': ur ? 'اہم' : 'Important',
        '': ur ? 'سب' : 'All',
        'soon': ur ? 'آج اور کل' : 'Today and tomorrow',
        'official': ur ? 'سرکاری' : 'Official',
        'lost': ur ? 'گمشدہ اور ملی ہوئی' : 'Lost and found',
      },
    );
  }
}

/// The notice form. [old] with an id is corrected; with status 'copy' it is the ended notice a new one starts from, and
/// needs new times. The server ignores fields that do not belong to the chosen type.
EntryForm noticeForm({
  required DisApiClient api,
  required bool ur,
  required Map<String, dynamic>? old,
  required String expiry,
  required Widget Function(EntryFormState f) until,
  String? reason,
}) {
  final id = old?['id'] as int?;
  final copy = old?['status'] == 'copy';
  final had = _photos(old ?? const {});
  final optional = ur ? ' (اختیاری)' : ' (optional)';
  const keys = ['type', 'lost', 'title', 'body', 'area', 'place', 'source', 'phone', 'whatsapp'];
  return EntryForm(
    title: id == null || copy ? (ur ? 'اعلان کریں' : 'Post a notice') : (ur ? 'اعلان میں ترمیم' : 'Edit notice'),
    sendLabel: ur ? 'جائزے کے لیے بھیجیں' : 'Send for review',
    isUr: ur,
    reason: reason,
    initial: {
      for (final k in keys) k: _s(old ?? const {}, k),
      for (final k in ['starts_at', 'ends_at']) k: copy || _s(old ?? const {}, k).length < 16 ? '' : _s(old!, k).substring(0, 16),
      'expires_at': expiry,
      'keep': had.join(','),
    },
    parts: (f) {
      final type = f.value('type');
      final now = pakistanNow();
      final today = DateTime(now.year, now.month, now.day);
      final last = DateTime(now.year, now.month, now.day + 60);
      final timed = {'cut', 'road'}.contains(type);
      return [
        FormPart(
          ur ? 'اعلان' : 'The notice',
          help: ur
              ? 'اس کے ساتھ آپ کا نام دکھایا جاتا ہے۔ دکانوں کی سیل اور پیشکشیں یہاں قبول نہیں کی جاتیں۔'
              : 'Your name is shown with it. Shop sales and offers are not accepted here.',
          children: [
            f.pick('type', ur ? 'اعلان کی قسم' : 'Type of notice', noticeTypes(ur)),
            if (type == 'lost')
              f.pick('lost', ur ? 'گم ہوئی یا ملی؟' : 'Lost or found?', {
                'lost': ur ? 'میری کوئی چیز گم ہوئی ہے' : 'I lost something',
                'found': ur ? 'مجھے کوئی چیز ملی ہے' : 'I found something',
              }),
            f.text('title', ur ? 'عنوان' : 'Title', min: 5, max: 150),
            f.text('body', ur ? 'تفصیل' : 'Details', min: 10, max: 2000, lines: 4),
            if (type == 'lost' && f.value('lost') == 'found')
              Text(ur
                  ? 'ایک نشانی اپنے پاس رکھیں تاکہ اصل مالک ثابت کر سکے کہ چیز اسی کی ہے۔'
                  : 'Keep one detail to yourself, so the real owner can prove it is theirs.'),
          ],
        ),
        FormPart(
          ur ? 'کب اور کہاں' : 'When and where',
          help: ur ? 'وقت ختم ہونے پر اعلان خود ہٹ جاتا ہے۔' : 'The notice ends by itself when its time is over.',
          children: [
            f.text('area', ur ? 'علاقہ / محلہ' : 'Area / Mohalla', min: 2, max: 100, hint: ur ? 'صدر، کینٹ' : 'Saddar, Cantt'),
            if (type == 'event' || type == 'death') f.text('place', ur ? 'مقام' : 'Place', max: 150),
            if (timed || {'office', 'event', 'death'}.contains(type))
              f.dateTime('starts_at', (ur ? 'آغاز' : 'Starts') + (type == 'office' ? optional : ''),
                  // a power cut or roadwork may already have begun
                  first: timed ? DateTime(now.year, now.month, now.day - 60) : today,
                  last: type == 'office' ? DateTime(now.year + 1, now.month, now.day) : last,
                  optional: type == 'office'),
            if (timed || type == 'event') f.dateTime('ends_at', (ur ? 'اختتام' : 'Ends') + (timed ? '' : optional), first: today, last: last, optional: !timed),
            if (!timed && type != 'event' && type != 'death') until(f),
          ],
        ),
        FormPart(
          ur ? 'تصویریں' : 'Pictures',
          help: ur ? 'تقریب کا پوسٹر، دفتر کا خط، یا گمشدہ چیز۔ یہ سب کو نظر آئیں گی۔' : 'An event poster, an office letter, or the lost thing. Everyone will see them.',
          children: [f.photos(max: 3, saved: (file) => postPicture(api, file, size: 84))],
        ),
        if (_proven.contains(type))
          FormPart(
            ur ? 'ثبوت' : 'Proof',
            help: ur
                ? 'لکھیں کہ یہ خبر کہاں سے ہے، یا اوپر خط کی تصویر لگائیں۔ ہماری ٹیم اس کی جانچ کرتی ہے۔'
                : 'Write where this news is from, or add a picture of the letter above. Our team checks it.',
            children: [
              f.text('source', ur ? 'یہ کہاں سے ہے؟' : 'Where is it from?', min: f.hasPhotos ? 0 : 1, max: 150, hint: ur ? 'دفتر کا نام، خط یا ویب سائٹ' : 'Office name, letter or website'),
            ],
          ),
        FormPart(
          ur ? 'رابطہ' : 'Contact',
          help: ur ? 'یہ سب کو نظر آتا ہے۔ گمشدہ یا ملی ہوئی چیز کے لیے ضروری ہے۔' : 'Everyone sees this. It is needed for lost and found.',
          children: [
            f.text('phone', (ur ? 'فون نمبر' : 'Phone number') + (type == 'lost' ? '' : optional), min: 0, max: 20, hint: '0300-1234567', keyboard: TextInputType.phone),
            f.text('whatsapp', (ur ? 'واٹس ایپ' : 'WhatsApp') + (type == 'lost' ? '' : optional), min: 0, max: 20, hint: '0300-1234567', keyboard: TextInputType.phone),
          ],
        ),
      ];
    },
    send: (v) {
      final keep = v['keep']!.split(',');
      return api.sendPost(
        'notices',
        {
          for (final k in [...keys, 'starts_at', 'ends_at', 'expires_at']) k: v[k] ?? '',
          'drop': had.where((f) => !keep.contains(f)).join(','),
        },
        id: copy ? null : id,
        copyOf: copy ? id : null,
        photoPaths: (v['photos'] ?? '').split('\n').where((p) => p.isNotEmpty).toList(),
      );
    },
  );
}
