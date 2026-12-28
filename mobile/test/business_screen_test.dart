import 'dart:async';
import 'dart:convert';
import 'package:dis_mobile/screens/account_screen.dart';
import 'package:dis_mobile/screens/business_screen.dart';
import 'package:dis_mobile/screens/check_screen.dart';
import 'package:dis_mobile/screens/business_module_screen.dart';
import 'package:dis_mobile/services/api_client.dart';
import 'package:dis_mobile/theme/dis_theme.dart';
import 'package:dis_mobile/theme/module_style.dart';
import 'package:dis_mobile/widgets/details_fields.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

const _json = {'content-type': 'application/json; charset=utf-8'};

Map<String, dynamic> place(int id, String name, [Map<String, dynamic> more = const {}]) => {
      'id': id, 'name': name, 'category': 'school', 'category_label': 'Schools', 'area': 'Saddar', 'phone': '0300-0000001', 'address': 'Main Road', //
      'lat': null, 'lng': null, 'distance_km': null, 'hours': null, 'description': null, 'verified': false, 'has_owner': false, 'status': 'approved',
      'sponsored': false, 'photos': [], 'details': [], 'tags': [], 'open': null, 'checked': null, 'checked_old': false, ...more,
    };

Map<String, dynamic> box(String field, String type, String label, {List<(String, String)> options = const [], List<String> values = const []}) => {
      'field': field, 'type': type, 'icon': 'check', 'label': label, //
      'options': [for (final (v, l) in options) {'value': v, 'label': l}],
      'values': values,
    };

const cats = [
  {'slug': 'school', 'icon': 'school', 'name_en': 'Schools', 'name_ur': 'سکول'},
  {'slug': 'doctor', 'icon': 'stethoscope', 'name_en': 'Doctors', 'name_ur': 'ڈاکٹر'},
];

void main() {
  final got = <Uri>[];
  final sent = <Map<String, dynamic>>[];
  final waits = <String, Completer<void>>{}; // a query key that is answered late
  late List<Map<String, dynamic>> fields;
  late Map<String, dynamic> fresh;
  late Map<String, dynamic> user;
  http.Response? refuse;
  var online = true;
  var formWorks = true;

  final filters = [
    {'name': 'f_open', 'label': 'Open now', 'single': false, 'options': []},
    {'name': 'f_for', 'label': 'For', 'single': true, 'options': [{'value': 'boys', 'label': 'Boys', 'count': 5}, {'value': 'girls', 'label': 'Girls', 'count': 6}]},
    {'name': 'f_also', 'label': 'Also', 'single': false, 'options': [{'value': 'van', 'label': 'School van', 'count': 7}]},
  ];

  DisApiClient api() => DisApiClient(
        baseUrl: 'http://test/api/v1',
        bearerToken: 't',
        client: MockClient((r) async {
          if (!online) throw http.ClientException('offline');
          http.Response ok(Object? d) => http.Response.bytes(utf8.encode(jsonEncode({'ok': true, 'data': d})), 200, headers: _json);
          if (r.method == 'POST') {
            sent.add(jsonDecode(r.body) as Map<String, dynamic>);
            final no = refuse;
            refuse = null;
            return no ?? ok({'updated': true});
          }
          final q = r.url.queryParameters;
          got.add(r.url);
          if (r.url.path.endsWith('auth.php')) {
            return ok({'user': user, 'donor': null, 'listings': [place(5, 'My School')], 'claims': [], 'jobs': [], 'notices': [], 'blood': [], 'blood_for_me': []});
          }
          if (q.containsKey('form')) {
            if (!formWorks) return http.Response('{"ok":false,"error":"Not now"}', 500, headers: _json);
            return ok({'item': place(5, 'My School', {'description': 'Fresh words'}), 'version': 'v1', 'fields': fields});
          }
          if (q.containsKey('id')) return ok(fresh);
          if (q.containsKey('to_check')) {
            return ok({'items': [place(5, 'My School'), place(6, 'No Phone School', {'phone': null})], 'total': 2, 'page': 1, 'counts': {'never': 2, 'old': 1, 'mine': 0}, 'areas': ['Saddar']});
          }
          for (final e in waits.entries) {
            if (q.containsKey(e.key)) await e.value.future;
          }
          final girls = q['f_for-girls'] == '1';
          return ok({
            'items': [place(1, girls ? 'Girls School' : 'Any School', {'open': true, 'tags': ['Girls', 'From Rs 1,000 a month'], 'checked': 'Checked by phone on 20 Dec 2026'})],
            'total': 1,
            'filters': q['category'] == 'school' ? filters : [],
          });
        }),
      );

  void big(WidgetTester t) {
    t.view.physicalSize = const Size(800, 3400);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
  }

  Widget app(Widget home, {bool ur = false}) => MaterialApp(
        builder: (c, child) => MediaQuery(
          data: MediaQuery.of(c).copyWith(disableAnimations: true), // the orb never stops by itself
          child: Directionality(textDirection: ur ? TextDirection.rtl : TextDirection.ltr, child: child!),
        ),
        home: home,
      );
  Widget dir(DisApiClient a, {bool ur = false}) => app(
        Scaffold(
          body: ModuleScope(
            style: moduleStyle('school', cats),
            onBack: () {},
            onAskLehar: () {},
            child: BusinessModuleScreen(api: a, category: 'school', isUr: ur),
          ),
        ),
        ur: ur,
      );
  Map<String, String> last() => got.lastWhere((u) => u.path.endsWith('listings.php')).queryParameters;
  String plain(String s) => s.replaceAll(RegExp('[\u2066-\u2069]'), '');
  Finder says(String s) => find.byWidgetPredicate((w) => w is Text && plain(w.data ?? w.textSpan?.toPlainText() ?? '').contains(s));

  setUp(() {
    got.clear();
    sent.clear();
    waits.clear();
    refuse = null;
    online = true;
    formWorks = true;
    SharedPreferences.setMockInitialValues({});
    fresh = place(1, 'Any School');
    user = {'id': 1, 'name': 'H', 'email': 'h@example.com', 'area': 'A', 'phone': '1', 'uses': [], 'is_admin': false, 'rates_helper': false, 'listings_helper': true};
    fields = [
      box('for', 'choice', 'For', options: [('boys', 'Boys'), ('girls', 'Girls')], values: ['girls']),
      box('fee_from', 'money', 'Monthly fee from', values: ['1000']),
      box('admission', 'date', 'Admissions open until'),
      box('also', 'ticks', 'Also', options: [('van', 'School van'), ('hostel', 'Hostel')], values: ['van']),
      box('new_kind', 'rating', 'Made later'), // a type this app does not know
    ];
  });

  testWidgets('directory shows details and filters from the server', (t) async {
    big(t);
    await t.pumpWidget(dir(api()));
    await t.pumpAndSettle();
    expect(find.text('From Rs 1,000 a month'), findsOneWidget);
    expect(find.text('Open now'), findsNWidgets(2)); // the filter and the card
    expect(says('Checked by phone on 20 Dec 2026'), findsOneWidget);
    await t.tap(find.text('School van'));
    await t.pumpAndSettle();
    expect(last()['f_also-van'], '1');
    expect(says('whose details we do not know'), findsOneWidget);
    await t.tap(find.text('For'));
    await t.pumpAndSettle();
    await t.tap(find.text('Girls').last);
    await t.pumpAndSettle();
    expect([last()['f_for-girls'], last()['f_also-van']], ['1', '1']);
    expect(find.text('Girls School'), findsOneWidget);
    await t.tap(find.text('For: Girls'));
    await t.pumpAndSettle();
    await t.tap(find.text('Boys'));
    await t.pumpAndSettle();
    expect([last()['f_for-girls'], last()['f_for-boys']], [null, '1']);
    await t.ensureVisible(find.text('Clear filters'));
    await t.pump();
    await t.tap(find.text('Clear filters'));
    await t.pumpAndSettle();
    expect(last().keys.where((k) => k.startsWith('f_')), isEmpty);
  });

  testWidgets('a slow older answer does not replace a newer one', (t) async {
    big(t);
    await t.pumpWidget(dir(api()));
    await t.pumpAndSettle();
    waits['f_for-girls'] = Completer();
    await t.tap(find.text('For'));
    await t.pumpAndSettle();
    await t.tap(find.text('Girls').last);
    await t.pump();
    await t.pump(const Duration(milliseconds: 400));
    await t.ensureVisible(find.text('Clear filters'));
    await t.pump();
    await t.tap(find.text('Clear filters'));
    await t.pump();
    await t.pump(const Duration(milliseconds: 400));
    waits['f_for-girls']!.complete();
    await t.pumpAndSettle();
    expect(find.text('Any School'), findsOneWidget);
    expect(find.text('Girls School'), findsNothing);
  });

  testWidgets('a saved list never says that a place is open now', (t) async {
    big(t);
    await t.pumpWidget(dir(api()));
    await t.pumpAndSettle();
    online = false;
    await t.pumpWidget(const SizedBox());
    await t.pumpWidget(dir(api()));
    await t.pumpAndSettle();
    expect(find.text('Any School'), findsOneWidget);
    expect(find.text('Open now'), findsOneWidget); // only the filter
  });

  testWidgets('switching the language asks the server again', (t) async {
    big(t);
    final a = api();
    await t.pumpWidget(dir(a));
    await t.pumpAndSettle();
    final before = got.length;
    await t.pumpWidget(dir(a, ur: true));
    await t.pumpAndSettle();
    expect(got.length, before + 1);
    expect(last()['category'], 'school');
  });

  testWidgets('business page with details', (t) async {
    big(t);
    fresh = place(1, 'Any School', {
      'open': true, 'hours': 'Mon-Thu 9am-5pm, Fri 9am-1pm', 'checked': 'Checked by a visit on 20 Dec 2026', 'has_owner': true, //
      'details': [
        {'field': 'fee_from', 'icon': 'banknote', 'label': 'Monthly fee from', 'text': 'Rs 1,000'},
        {'field': 'x', 'icon': 'no-such-icon', 'label': 'Made later', 'text': 'Yes'},
      ],
    });
    await t.pumpWidget(app(BusinessScreen(item: place(1, 'Any School'), api: api(), isUr: false)));
    await t.pumpAndSettle();
    for (final s in ['Any School', 'Open now', 'Good to know', 'Monthly fee from', 'Rs 1,000', 'Made later', 'Checked by a visit on 20 Dec 2026', 'Fri 9am-1pm']) {
      expect(says(s), findsWidgets, reason: s);
    }
    expect(says('We do not know'), findsNothing);
    expect(find.text('Is this your business?'), findsNothing);
  });

  testWidgets('business page without details or internet', (t) async {
    big(t);
    online = false;
    await t.pumpWidget(app(BusinessScreen(item: place(1, 'Any School', {'open': true}), api: api(), isUr: false)));
    await t.pumpAndSettle();
    expect(find.text('Good to know'), findsNothing);
    expect(find.text('Open now'), findsNothing); // not known without asking the server now
    expect(says('We do not know the hours or other details yet. Please call before you go.'), findsOneWidget);
    expect(find.text('Is this your business?'), findsOneWidget);
  });

  testWidgets('an unknown category icon falls back to the shop icon, the new ones have their own', (t) async {
    expect(disCategoryIcon('no-such-icon'), Icons.storefront_rounded);
    for (final s in ['party-popper', 'hall', 'car', 'vehicle', 'house', 'property', 'printer', 'printing', 'solar-panel', 'solar', 'dumbbell', 'fitness']) {
      expect(disCategoryIcon(s), isNot(Icons.storefront_rounded), reason: s);
    }
  });

  Future<void> openOwn(WidgetTester t) async {
    big(t);
    await t.pumpWidget(app(AccountScreen(api: api(), categories: cats, isUr: false, onAuthChanged: () {})));
    await t.pumpAndSettle();
    await t.tap(find.text('Edit').at(1));
    await t.pumpAndSettle();
  }

  testWidgets('the owner sees and saves details; an error stays beside its box', (t) async {
    await openOwn(t);
    expect(find.text('Fresh words'), findsOneWidget);
    expect(find.text('Made later'), findsNothing);
    await t.tap(find.text('School van'));
    await t.tap(find.text('Hostel'));
    await t.tap(find.text('Boys'));
    await t.enterText(find.widgetWithText(TextFormField, 'Monthly fee from'), '80-100');
    refuse = http.Response('{"ok":false,"error":"Write one number.","field":"d_fee_from"}', 422, headers: _json);
    await t.tap(find.text('Save changes'));
    await t.pumpAndSettle();
    expect(find.descendant(of: find.widgetWithText(TextFormField, 'Monthly fee from'), matching: find.text('Write one number.')), findsOneWidget);
    await t.enterText(find.widgetWithText(TextFormField, 'Monthly fee from'), '1200');
    await t.tap(find.text('Save changes'));
    await t.pumpAndSettle();
    expect(find.text('Save changes'), findsNothing);
    final s = sent.last;
    expect([s['action'], s['version'], s['details'], s['d_for'], s['d_fee_from'], s['d_also-hostel'], s['d_also-van'] ?? ''], ['update', 'v1', '1', 'boys', '1200', '1', '']);
  });

  testWidgets('an edit form does not open when the saved details cannot be loaded', (t) async {
    formWorks = false;
    await openOwn(t);
    expect(find.text('Save changes'), findsNothing);
    expect(find.text('Not now'), findsOneWidget);
  });

  testWidgets('details that were not loaded are never sent', (t) async {
    expect(withDetails({'category': 'school', 'details': 'school', 'd_for': 'boys'}), {'category': 'school', 'details': '1', 'd_for': 'boys'});
    expect(withDetails({'category': 'doctor', 'details': 'school', 'd_for': 'boys'}), {'category': 'doctor'});
    expect(withDetails({'phone': '1'}), {'phone': '1'});
  });

  testWidgets('helper list, form, later, and only for helpers', (t) async {
    big(t);
    await t.pumpWidget(app(AccountScreen(api: api(), categories: cats, isUr: false, onAuthChanged: () {})));
    await t.pumpAndSettle();
    await t.tap(find.text('Open the list'));
    await t.pumpAndSettle();
    expect(find.byType(CheckScreen), findsOneWidget);
    expect(find.text('Never checked 2'), findsOneWidget);
    expect(says('No phone, visit needed'), findsOneWidget);
    await t.tap(find.text('No answer, later').first);
    await t.pumpAndSettle();
    expect(sent.last, {'action': 'later', 'id': 5});
    await t.tap(find.text('Enter details').first);
    await t.pumpAndSettle();
    await t.tap(find.text('Save details'));
    await t.pumpAndSettle();
    expect(find.text('Please choose one'), findsOneWidget); // how it was checked
    expect(sent.length, 1);
    await t.tap(find.text('By phone'));
    await t.enterText(find.widgetWithText(TextFormField, 'Phone number'), '0300-0000009');
    final before = got.length;
    await t.tap(find.text('Save details'));
    await t.pumpAndSettle();
    expect([sent.last['action'], sent.last['how'], sent.last['version'], sent.last['details'], sent.last.containsKey('hours')], ['check', 'phone', 'v1', '1', false]);
    expect(says('waits for our admin'), findsOneWidget);
    expect(got.skip(before).any((u) => u.queryParameters.containsKey('to_check')), isTrue); // fresh list
  });

  testWidgets('others do not see the helper list', (t) async {
    big(t);
    user['listings_helper'] = false;
    await t.pumpWidget(app(AccountScreen(api: api(), categories: cats, isUr: false, onAuthChanged: () {})));
    await t.pumpAndSettle();
    expect(find.text('Open the list'), findsNothing);
  });

  testWidgets('Urdu on a narrow phone', (t) async {
    t.view.physicalSize = const Size(320, 700);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    await t.pumpWidget(dir(api(), ur: true));
    await t.pumpAndSettle();
    expect(find.text('ابھی کھلا ہے'), findsWidgets);
    await t.tap(find.text('Any School'));
    await t.pumpAndSettle();
    expect(Directionality.of(t.element(find.byType(BusinessScreen))), TextDirection.rtl);
    expect(find.text('رابطہ اور اوقات'), findsOneWidget);
    await t.pumpWidget(const SizedBox());
    await t.pumpWidget(app(CheckScreen(api: api(), categories: cats, isUr: true, isAdmin: false), ur: true));
    await t.pumpAndSettle();
    expect(find.text('تفصیلات لکھیں'), findsWidgets);
    expect(t.takeException(), isNull);
  });
}
