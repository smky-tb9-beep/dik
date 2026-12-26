import 'dart:convert';
import 'package:dis_mobile/main.dart';
import 'package:dis_mobile/screens/account_screen.dart';
import 'package:dis_mobile/screens/notices_screen.dart';
import 'package:dis_mobile/services/api_client.dart';
import 'package:dis_mobile/widgets/status_dot.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Pakistan time [d] from now, as the server writes it.
String at(Duration d) => pakistanNow().add(d).toIso8601String().substring(0, 19).replaceFirst('T', ' ');
String day(int n) => at(Duration(days: n)).substring(0, 10);

Map<String, dynamic> notice(int id, [Map<String, dynamic> more = const {}]) => {
      'id': id, 'title': 'Notice $id', 'body': 'Line repair work.', 'poster': 'Test', 'type': 'cut', 'lost': null, 'area': 'Saddar', 'place': null, 'source': 'Letter',
      'starts_at': '${day(1)} 09:00:00', 'ends_at': '${day(1)} 14:30:00', 'expires_at': day(1), 'created_at': day(0), 'phone': '0300-0000003', 'whatsapp': null,
      'official': false, 'important': false, 'sponsored': false, 'photos': [], ...more,
    };

void main() {
  String plain(String s) => s.replaceAll(RegExp('[\u2066\u2069]'), '');
  final sent = <http.Request>[];
  var items = <Map<String, dynamic>>[];
  var profile = <String, dynamic>{};
  var online = true;

  DisApiClient api() => DisApiClient(
        baseUrl: 'http://test/api/v1',
        bearerToken: 't',
        client: MockClient((r) async {
          if (!online) throw http.ClientException('offline');
          if (r.method != 'GET') sent.add(r);
          final list = {'items': items, 'total': items.length, 'areas': ['Saddar'], 'counts': {'all': items.length}};
          return http.Response(jsonEncode({'ok': true, 'data': r.url.path.endsWith('notices.php') ? list : profile}), 200);
        }),
      );

  void big(WidgetTester t) {
    t.view.physicalSize = const Size(800, 5000);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
  }

  setUp(() {
    sent.clear();
    items = [];
    online = true;
    SharedPreferences.setMockInitialValues({});
    profile = {'user': {'id': 1, 'name': 'Test Owner', 'email': 'a@example.com', 'area': 'Saddar', 'phone': '0300-0000001', 'uses': []}, 'donor': null, 'listings': [], 'claims': [], 'jobs': [], 'notices': []};
  });

  test('when a notice is, and when it has ended', () {
    expect(plain(noticeWhen(notice(1), false)), 'Tomorrow, 9am to 2:30pm');
    expect(plain(noticeWhen(notice(1, {'ends_at': '2099-03-04 18:00:00'}), false)), 'Tomorrow, 9am to 4 Mar 2099, 6pm');
    expect(plain(noticeWhen({'expires_at': '2099-03-04'}, false)), 'Until 4 Mar 2099');
    expect(StatusDot.expired(notice(1, {'expires_at': day(0), 'ends_at': at(const Duration(seconds: -5))})), isTrue);
    expect(StatusDot.expired(notice(1, {'expires_at': day(0), 'ends_at': at(const Duration(minutes: 5))})), isFalse);
    expect([StatusDot.expired({'expires_at': day(-1)}), StatusDot.expired({'expires_at': day(0)})], [true, false]);
    expect([noticeExtends(notice(1)), noticeExtends({'type': 'lost'}), noticeExtends({'type': 'death'}), noticeExtends({'type': 'event'})], ['ends_at', 'expires_at', null, null]);
  });

  Future<void> shell(WidgetTester t) async {
    await t.pumpWidget(MaterialApp(home: DisShell(api: api(), isUr: false, isDark: false, onToggleLang: () {}, onToggleDark: () {})));
    for (var i = 0; i < 8; i++) {
      await t.pump(const Duration(milliseconds: 100));
    }
  }

  Future<void> comeBack(WidgetTester t) async {
    for (final s in [AppLifecycleState.inactive, AppLifecycleState.hidden, AppLifecycleState.paused, AppLifecycleState.hidden, AppLifecycleState.inactive, AppLifecycleState.resumed]) {
      t.binding.handleAppLifecycleStateChanged(s);
    }
    for (var i = 0; i < 8; i++) {
      await t.pump(const Duration(milliseconds: 100));
    }
  }

  testWidgets('popup: once per notice, again only for a new one, never without internet or for an ended one', (t) async {
    big(t);
    items = [notice(5, {'important': true, 'official': true}), notice(4, {'important': true}), notice(3, {'important': true, 'ends_at': at(const Duration(minutes: -1))})];
    await shell(t);
    expect([find.text('Important notice').evaluate().length, find.text('Notice 5').evaluate().length], [1, 1]);
    expect(find.text('See all important notices (2)'), findsOneWidget);
    expect(find.text('Official'), findsOneWidget);
    await t.tap(find.text('Close'));
    await comeBack(t);
    expect(find.text('Important notice'), findsNothing);
    items.insert(0, notice(6, {'important': true}));
    online = false;
    await comeBack(t);
    expect(find.text('Important notice'), findsNothing);
    online = true;
    await comeBack(t);
    expect(find.text('Notice 6'), findsOneWidget);
    await t.tap(find.text('See notice'));
    for (var i = 0; i < 8; i++) {
      await t.pump(const Duration(milliseconds: 100));
    }
    expect(find.text('A member shared this. Our team has not confirmed it with the office.'), findsOneWidget);
    items.insert(0, notice(7, {'important': true}));
    await comeBack(t); // another page is open: do not interrupt
    expect(find.text('Important notice'), findsNothing);
  });

  testWidgets('without internet the saved list hides what has ended since', (t) async {
    big(t);
    items = [notice(1), notice(2, {'ends_at': at(const Duration(minutes: -1))})];
    Widget tab() => MaterialApp(home: Scaffold(body: NoticesTab(key: UniqueKey(), api: api(), isUr: false, onPost: () {})));
    await t.pumpWidget(tab());
    await t.pumpAndSettle();
    expect(find.text('Notice 2'), findsOneWidget); // the server decides while there is internet
    online = false;
    await t.pumpWidget(tab());
    await t.pumpAndSettle();
    expect([find.text('Notice 1').evaluate().length, find.text('Notice 2').evaluate().length, find.text('Show more').evaluate().length], [1, 0, 0]);
    expect(find.text('No internet. These notices were saved earlier.'), findsOneWidget);
  });

  Future<void> pick(WidgetTester t, String field, String choice) async {
    await t.tap(find.text(field));
    await t.pumpAndSettle();
    await t.tap(find.text(choice).last);
    await t.pumpAndSettle();
  }

  testWidgets('the form asks what the type needs, and sends it', (t) async {
    big(t);
    await t.pumpWidget(MaterialApp(
      home: Builder(builder: (c) => TextButton(
        onPressed: () => Navigator.of(c).push(MaterialPageRoute(builder: (_) => noticeForm(api: api(), ur: false, old: null, expiry: day(7), until: (f) => f.date('expires_at', 'Show until', first: DateTime.now(), last: DateTime(2099))))),
        child: const Text('go'),
      )),
    ));
    await t.tap(find.text('go'));
    await t.pumpAndSettle();
    List<bool> shown() => [for (final s in ['Starts', 'Ends', 'Where is it from?', 'Show until', 'Place', 'Lost or found?']) find.text(s).evaluate().isNotEmpty];
    expect(shown(), [false, false, false, true, false, false]);
    await pick(t, 'Type of notice', 'Death or funeral');
    expect(shown(), [true, false, false, false, true, false]);
    await pick(t, 'Death or funeral', 'Lost and found');
    expect(shown(), [false, false, false, true, false, true]);
    await pick(t, 'Lost and found', 'Road or traffic');
    expect(shown(), [true, true, true, false, false, false]);
    for (final (l, v) in [('Title', 'Road closed'), ('Details', 'Repair work all day.'), ('Area / Mohalla', 'Saddar'), ('Where is it from?', 'Office letter')]) {
      await t.enterText(find.widgetWithText(TextFormField, l), v);
    }
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    expect([sent.length, find.text('Please choose a date and time').evaluate().length], [0, 2]);
    for (final s in ['Starts', 'Ends']) {
      await t.tap(find.text(s));
      await t.pumpAndSettle();
      await t.tap(find.text('OK'));
      await t.pumpAndSettle();
      await t.tap(find.text('OK'));
      await t.pumpAndSettle();
    }
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    final body = sent.single.body;
    String f(String k) => RegExp('name="$k"\r\n(?:content-[^\r]+\r\n)*\r\n(.*?)\r\n--', caseSensitive: false, dotAll: true).firstMatch(body)?[1] ?? '';
    expect([f('action'), f('type'), f('source')], ['create', 'road', 'Office letter']);
    expect(f('starts_at'), matches(r'^\d{4}-\d\d-\d\d \d\d:\d\d$'));
  });

  testWidgets('My account: what can be done with each notice', (t) async {
    big(t);
    profile['notices'] = [
      notice(1, {'status': 'approved', 'type': 'lost', 'lost': 'lost', 'title': 'Brown bag', 'starts_at': null, 'ends_at': null, 'expires_at': day(5)}),
      notice(2, {'status': 'solved', 'title': 'Old keys'}),
      notice(3, {'status': 'approved', 'type': 'death', 'title': 'Funeral', 'ends_at': null}),
    ];
    await t.pumpWidget(MaterialApp(home: AccountScreen(api: api(), categories: const [], isUr: false, onAuthChanged: () {})));
    await t.pumpAndSettle();
    int n(String s) => find.text(s).evaluate().length;
    expect([n('Found / solved'), n('Extend'), n('Take down'), n('Post again'), n('Solved'), n('Mark as filled')], [1, 1, 2, 1, 1, 0]);
    await t.tap(find.text('Found / solved'));
    await t.pumpAndSettle();
    await t.tap(find.text('Yes, solved'));
    await t.pumpAndSettle();
    expect(jsonDecode(sent.single.body), {'action': 'solve', 'id': 1});
    await t.tap(find.text('Extend'));
    await t.pumpAndSettle();
    await t.tap(find.text('OK'));
    await t.pumpAndSettle();
    final b = jsonDecode(sent.last.body) as Map;
    expect([b['action'], '${b['expires_at']}'.compareTo(day(5)) > 0], ['extend', true]);
    await t.tap(find.text('Post again'));
    await t.pumpAndSettle();
    expect(find.text('Post a notice'), findsWidgets);
    expect(tester(t, 'Starts'), isTrue);
  });
}

/// The copied notice's time is asked again: its field is empty.
bool tester(WidgetTester t, String label) =>
    t.widget<InputDecorator>(find.ancestor(of: find.text(label), matching: find.byType(InputDecorator)).first).isEmpty;
