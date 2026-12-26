import 'dart:convert';
import 'package:dis_mobile/main.dart';
import 'package:dis_mobile/screens/account_screen.dart';
import 'package:dis_mobile/screens/donors_screen.dart';
import 'package:dis_mobile/services/api_client.dart';
import 'package:dis_mobile/widgets/status_dot.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Pakistan time [d] from now, as the server writes it.
String at(Duration d) => pakistanNow().add(d).toIso8601String().substring(0, 19).replaceFirst('T', ' ');

Map<String, dynamic> ask(int id, [Map<String, dynamic> more = const {}]) => {
      'id': id, 'bags': 2, 'givers': ['B-', 'O-'], 'blood_group': 'B-', 'hospital': 'Hospital $id', 'area': 'Saddar', 'needed_at': at(const Duration(days: 1)),
      'contact_name': 'Relative', 'phone': '0300-0000009', 'whatsapp': null, 'note': null, ...more,
    };

Map<String, dynamic> donor(int id, String group) =>
    {'id': id, 'name': 'Donor $id', 'blood_group': group, 'area': 'Saddar', 'phone': null, 'whatsapp': null, 'best_time': null, 'last_donated': null, 'last_gave': id == 1 ? '2026-03' : null, 'available': true};

void main() {
  final got = <Uri>[];
  final sent = <Map<String, dynamic>>[];
  var donors = <Map<String, dynamic>>[];
  var blood = <Map<String, dynamic>>[];
  var profile = <String, dynamic>{};
  String? refuse;
  var online = true;

  DisApiClient api({String? token = 't'}) => DisApiClient(
        baseUrl: 'http://test/api/v1',
        bearerToken: token,
        client: MockClient((r) async {
          if (!online) throw http.ClientException('offline');
          http.Response ok(Object? d) => http.Response(jsonEncode({'ok': true, 'data': d}), 200);
          final page = r.url.pathSegments.last;
          if (r.method == 'POST') {
            sent.add({...jsonDecode(r.body) as Map<String, dynamic>, 'to': page});
            if (refuse != null) return http.Response(jsonEncode({'ok': false, 'error': refuse}), 422);
            return ok({'number': {'phone': '0300-0000021', 'whatsapp': '0300-0000022', 'best_time': 'evening'}, 'donor': profile['donor']});
          }
          got.add(r.url);
          final id = r.url.queryParameters['id'];
          if (page == 'blood.php' && id != null) {
            final one = blood.where((b) => '${b['id']}' == id);
            return one.isEmpty ? http.Response(jsonEncode({'ok': false, 'error': 'ended'}), 404) : ok({'request': one.first});
          }
          return ok(switch (page) {
            'blood.php' => {'items': blood},
            'donors.php' => {'items': donors, 'total': donors.length, 'mine': false},
            'notices.php' => {
                'items': [
                  {'id': 5, 'title': 'Notice 5', 'body': 'Text.', 'type': 'cut', 'important': true, 'expires_at': '2099-01-01'},
                ],
                'total': 1,
              },
            _ => profile,
          });
        }),
      );

  void big(WidgetTester t) {
    t.view.physicalSize = const Size(800, 5000);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
  }

  int n(String s) => find.text(s).evaluate().length;
  String plain(String s) => s.replaceAll(RegExp('[\u2066-\u2069]'), '');
  Finder says(String s) => find.byWidgetPredicate((w) => w is Text && plain(w.data ?? '').contains(s));

  setUp(() {
    got.clear();
    sent.clear();
    refuse = null;
    online = true;
    donors = [donor(1, 'A+'), donor(2, 'O-')];
    blood = [];
    SharedPreferences.setMockInitialValues({});
    profile = {'user': {'id': 1, 'name': 'Test Owner', 'email': 'a@example.com', 'area': 'Saddar', 'phone': '0300-0000001', 'uses': []}, 'donor': null, 'listings': [], 'claims': [], 'jobs': [], 'notices': [], 'blood': [], 'blood_for_me': []};
  });

  Widget tab(DisApiClient a, {VoidCallback? login}) => MaterialApp(home: Scaffold(body: DonorsTab(api: a, isUr: false, onPost: (_) {}, onOpenAccount: login)));

  testWidgets('one number at a time, nothing of it kept on the phone, and gone after logging out', (t) async {
    big(t);
    final a = api();
    await t.pumpWidget(tab(a));
    await t.pumpAndSettle();
    expect(got.where((u) => u.path.endsWith('donors.php')).every((u) => u.queryParameters['page'] == '1'), isTrue); // without it the server opens 20 numbers
    expect([n('Show number'), n('Same group'), n('Report a problem')], [2, 0, 0]);
    await t.tap(says('A+').first);
    await t.pumpAndSettle();
    expect(got.last.queryParameters['blood_group'], 'A+');
    expect([n('Same group'), says('Can usually give to A+').evaluate().length, says('Last gave in Mar 2026').evaluate().length], [1, 1, 1]);
    expect(says('2 donors can usually give to A+. The hospital always tests and decides.'), findsOneWidget);
    await t.tap(find.text('Show number').first);
    await t.pumpAndSettle();
    expect([sent.single['action'], sent.single['id']], ['open', 1]);
    expect([says('0300-0000021').evaluate().length, n('Show number'), n('Report a problem'), says('Evening').evaluate().length], [1, 1, 1, 1]);
    final prefs = await SharedPreferences.getInstance();
    expect(prefs.getKeys().any((k) => '${prefs.get(k)}'.contains('0300')), isFalse);
    a.bearerToken = null;
    await t.pumpWidget(tab(a));
    await t.pumpAndSettle();
    expect([says('0300-0000021').evaluate().length, n('Log in to see the number')], [0, 2]);
  });

  testWidgets('the daily limit is told, a report is sent, and a guest is led to the login', (t) async {
    big(t);
    await t.pumpWidget(tab(api()));
    await t.pumpAndSettle();
    refuse = 'You have opened 20 numbers today.';
    await t.tap(find.text('Show number').first);
    await t.pumpAndSettle();
    expect([n(refuse!), n('Show number')], [1, 2]);
    refuse = null;
    await t.tap(find.text('Show number').first);
    await t.pumpAndSettle();
    await t.tap(find.text('Report a problem'));
    await t.pumpAndSettle();
    await t.tap(find.text('Send report'));
    await t.pumpAndSettle();
    expect(n('Please choose one'), 1);
    await t.tap(find.text('Choose…'));
    await t.pumpAndSettle();
    await t.tap(find.text('Asked for money').last);
    await t.pumpAndSettle();
    await t.tap(find.text('Send report'));
    await t.pumpAndSettle();
    expect([sent.last['action'], sent.last['id'], sent.last['reason']], ['report', 1, 'money']);
    var login = 0;
    await t.pumpWidget(const SizedBox());
    await t.pumpWidget(tab(api(token: null), login: () => login++));
    await t.pumpAndSettle();
    await t.tap(find.text('Log in to see the number').first);
    expect(login, 1);
  });

  testWidgets('without internet the list says so, and shows nobody', (t) async {
    big(t);
    online = false;
    await t.pumpWidget(tab(api()));
    await t.pumpAndSettle();
    expect([n('No internet connection. Please try again.'), n('Donor 1')], [1, 0]);
  });

  testWidgets('a request that was closed in the meantime shows only that it has ended', (t) async {
    big(t);
    blood = [ask(1), ask(2)];
    await t.pumpWidget(tab(api()));
    await t.pumpAndSettle();
    expect(find.byType(BloodCard), findsNWidgets(2));
    await t.tap(find.byType(BloodCard).first);
    await t.pumpAndSettle();
    expect([says('2 bags of B- needed').evaluate().length, says('0300-0000009').evaluate().length], [1, 1]);
    expect(find.text('Giving blood is free. Never pay for blood and never ask for money.'), findsOneWidget);
    await t.pageBack();
    await t.pumpAndSettle();
    blood = [ask(2)];
    await t.tap(find.byType(BloodCard).first);
    await t.pumpAndSettle();
    expect([n('This request has ended'), says('0300-0000009').evaluate().length], [1, 0]);
  });

  Future<void> settle(WidgetTester t) async {
    for (var i = 0; i < 10; i++) {
      await t.pump(const Duration(milliseconds: 100));
    }
  }

  Future<void> comeBack(WidgetTester t) async {
    for (final s in [AppLifecycleState.inactive, AppLifecycleState.hidden, AppLifecycleState.paused, AppLifecycleState.hidden, AppLifecycleState.inactive, AppLifecycleState.resumed]) {
      t.binding.handleAppLifecycleStateChanged(s);
    }
    await settle(t);
  }

  Widget shell(DisApiClient a) => MaterialApp(home: DisShell(api: a, isUr: false, isDark: false, onToggleLang: () {}, onToggleDark: () {}));

  testWidgets('popup: blood first, one at a time, each once; an ended one never', (t) async {
    big(t);
    blood = [ask(3)];
    profile['blood_for_me'] = [ask(2, {'needed_at': at(const Duration(minutes: -1))}), ask(3)];
    await t.pumpWidget(shell(api()));
    await settle(t);
    expect([says('2 bags needed at Hospital 3').evaluate().length, n('Needed tomorrow'), n('Important notice')], [1, 1, 0]);
    await t.tap(find.text('Close'));
    await comeBack(t);
    expect([n('Needed tomorrow'), n('Important notice')], [0, 1]);
    await t.tap(find.text('Close'));
    await comeBack(t);
    expect([n('Needed tomorrow'), n('Important notice')], [0, 0]);
    (profile['blood_for_me'] as List).add(ask(4));
    blood.add(ask(4));
    await comeBack(t);
    await t.tap(find.text('See request'));
    await settle(t);
    expect(find.byType(BloodScreen), findsOneWidget);
  });

  testWidgets('popup: a guest is not asked about blood, only shown the notice', (t) async {
    big(t);
    profile['blood_for_me'] = [ask(3)];
    await t.pumpWidget(shell(api(token: null)));
    await settle(t);
    expect([n('Important notice'), got.where((u) => u.path.endsWith('auth.php')).length], [1, 0]);
  });

  testWidgets('numbers that app 1.2 kept on the phone are deleted', (t) async {
    big(t);
    SharedPreferences.setMockInitialValues({'dis_cache_v1_donors_member_all': '0300-0000021', 'dis_cache_v1_mandi': '{}', 'dis_lang': 'en'});
    await t.pumpWidget(DisApp(apiClient: api(token: null)));
    await settle(t);
    final prefs = await SharedPreferences.getInstance();
    expect([prefs.containsKey('dis_cache_v1_donors_member_all'), prefs.containsKey('dis_cache_v1_mandi')], [false, true]);
  });

  Future<void> account(WidgetTester t, {String? form}) async {
    big(t);
    await t.pumpWidget(MaterialApp(home: AccountScreen(key: UniqueKey(), api: api(), categories: const [], isUr: false, onAuthChanged: () {}, open: form)));
    await t.pumpAndSettle();
  }

  Future<void> pick(WidgetTester t, String field, String choice) async {
    await t.tap(find.text(field));
    await t.pumpAndSettle();
    await t.tap(find.byWidgetPredicate((w) => w is Text && plain(w.data ?? '') == choice).last);
    await t.pumpAndSettle();
  }

  testWidgets('a new donor must tick both boxes; a listed one is not asked again', (t) async {
    await account(t, form: 'donor');
    await pick(t, 'Blood group', 'B-');
    await t.tap(find.text('Save'));
    await t.pumpAndSettle();
    expect([n('Please tick this to go on'), sent.length], [2, 0]);
    for (final e in find.byType(CheckboxListTile).evaluate().toList()) {
      await t.tap(find.byWidget(e.widget));
      await t.pump();
    }
    await t.tap(find.text('Save'));
    await t.pumpAndSettle();
    expect([for (final k in ['action', 'blood_group', 'healthy', 'agree', 'best_time', 'available', 'phone']) sent.single[k]], ['save', 'B-', '1', '1', 'any', 1, '0300-0000001']);
    profile['donor'] = {'blood_group': 'B-', 'area': 'Saddar', 'phone': '0300-0000001', 'status': 'approved', 'available': 1, 'hidden': 0, 'agreed_at': at(Duration.zero), 'state': 'on', 'opens': 3, 'last_donated': null, 'best_time': 'any'};
    await account(t, form: 'donor');
    expect(find.byType(CheckboxListTile), findsNothing);
  });

  testWidgets('My account: what a donor can do in each state', (t) async {
    final d = {'blood_group': 'B-', 'area': 'Saddar', 'phone': '0300-0000001', 'status': 'approved', 'available': 1, 'hidden': 0, 'agreed_at': '2026-01-01', 'opens': 3, 'last_donated': '2099-01-01'};
    Future<List<int>> state(String s, [Map<String, dynamic> more = const {}]) async {
      profile['donor'] = {...d, 'state': s, ...more};
      await account(t);
      return [n('I gave blood today'), n('I can give blood again'), n('Report a caller'), n('Yes, I can')];
    }

    expect(await state('on'), [1, 0, 1, 0]);
    expect([n('On the list'), says('3 people opened your number').evaluate().length], [1, 1]);
    expect(await state('away'), [0, 1, 1, 0]);
    expect(await state('rest'), [0, 0, 1, 0]);
    expect(says('back on 26 Mar 2099'), findsOneWidget); // 84 days later
    expect(await state('hidden', {'hidden': 1}), [0, 0, 0, 0]);
    expect(await state('pending', {'status': 'pending'}), [0, 0, 0, 0]);
    expect(await state('ask'), [1, 0, 1, 1]);
    await t.tap(find.text('Not now'));
    await t.pumpAndSettle();
    expect([sent.single['action'], sent.single['yes']], ['confirm', false]);
  });

  testWidgets('asking for blood: no number filled in, then straight to matching donors', (t) async {
    await account(t, form: 'blood');
    expect(find.text('0300-0000001'), findsNothing);
    await pick(t, 'Blood group', 'A+');
    for (final (l, v) in [('Hospital name', 'DHQ Hospital'), ('Area', 'Saddar'), ('Contact name', 'Relative'), ('Phone number', '03000000009')]) {
      await t.enterText(find.widgetWithText(TextFormField, l), v);
    }
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    expect([n('Please choose a date and time'), sent.length], [1, 0]);
    await t.tap(find.text('Needed by'));
    await t.pumpAndSettle();
    await t.tap(find.text('OK'));
    await t.pumpAndSettle();
    await t.tap(find.text('OK'));
    await t.pumpAndSettle();
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    expect([for (final k in ['action', 'to', 'blood_group', 'bags', 'hospital']) sent.single[k]], ['create', 'blood.php', 'A+', '1', 'DHQ Hospital']);
    expect(find.byType(DonorsTab), findsOneWidget);
    expect(got.lastWhere((u) => u.path.endsWith('donors.php')).queryParameters['blood_group'], 'A+');
    expect(find.textContaining('Do not wait for us'), findsOneWidget);
  });

  testWidgets('My account: what can be done with each request', (t) async {
    profile['blood'] = [
      ask(1, {'status': 'approved'}),
      ask(2, {'status': 'found'}),
      ask(3, {'status': 'rejected', 'reject_reason': 'No answer.'}),
      ask(4, {'status': 'pending'}),
      ask(5, {'status': 'approved', 'needed_at': at(const Duration(minutes: -1))}),
      ask(6, {'status': 'approved', 'needed_at': at(const Duration(days: 7))}),
    ];
    await account(t);
    expect([n('Blood found'), n('Extend'), n('Ask again'), n('Fix and resend'), n('Edit'), n('Take down'), n('Expired'), n('Live')], [3, 1, 2, 1, 2, 3, 1, 2]);
    await t.tap(find.widgetWithText(TextButton, 'Blood found').first);
    await t.pumpAndSettle();
    await t.tap(find.text('Yes, found'));
    await t.pumpAndSettle();
    expect([sent.last['action'], sent.last['id']], ['found', 1]);
    await t.tap(find.text('Extend'));
    await t.pumpAndSettle();
    await t.tap(find.text('OK'));
    await t.pumpAndSettle();
    await t.tap(find.text('OK'));
    await t.pumpAndSettle();
    expect([sent.last['action'], '${sent.last['needed_at']}'.compareTo(at(const Duration(days: 1))) > 0], ['extend', true]);
    await t.tap(find.text('Take down').first);
    await t.pumpAndSettle();
    await t.tap(find.text('Take down').last);
    await t.pumpAndSettle();
    expect([sent.last['action'], sent.last['to']], ['remove', 'blood.php']);
    await t.tap(find.text('Ask again').last);
    await t.pumpAndSettle();
    expect(find.text('Ask for blood'), findsWidgets);
    expect(t.widget<InputDecorator>(find.ancestor(of: find.text('Needed by'), matching: find.byType(InputDecorator)).first).isEmpty, isTrue);
  });
}
