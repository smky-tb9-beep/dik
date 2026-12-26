import 'dart:convert';
import 'package:dis_mobile/screens/account_screen.dart';
import 'package:dis_mobile/screens/rates_screen.dart';
import 'package:dis_mobile/services/api_client.dart';
import 'package:dis_mobile/widgets/entry_form.dart';
import 'package:dis_mobile/widgets/status_dot.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

String ago(int days) => isoDate(pakistanNow().subtract(Duration(days: days)));

Map<String, dynamic> price(int id, String name, String range, int days, {num? change, String group = 'veg', String unit = 'kg'}) =>
    {'id': id, 'name_en': name, 'name_ur': 'اردو $name', 'group': group, 'unit_en': unit, 'unit_ur': unit, 'date': ago(days), 'range': range, 'change': change};

Map<String, dynamic> field(int id, String name, {Map<String, String>? saved, Map<String, String>? last}) =>
    {'id': id, 'name_en': name, 'name_ur': name, 'group': 'veg', 'unit_en': 'kg', 'unit_ur': 'kg', 'saved': saved, 'last': last};

const _json = {'content-type': 'application/json; charset=utf-8'};

void main() {
  final got = <Uri>[];
  final sent = <Map<String, dynamic>>[];
  var lists = <String, dynamic>{};
  var form = <Map<String, dynamic>>[];
  var user = <String, dynamic>{};
  http.Response? refuse;
  var online = true;

  DisApiClient api() => DisApiClient(
        baseUrl: 'http://test/api/v1',
        bearerToken: 't',
        client: MockClient((r) async {
          if (!online) throw http.ClientException('offline');
          http.Response ok(Object? d) => http.Response.bytes(utf8.encode(jsonEncode({'ok': true, 'data': d})), 200, headers: _json);
          if (r.method == 'POST') {
            final body = jsonDecode(r.body) as Map<String, dynamic>;
            sent.add(body);
            final no = refuse;
            refuse = null;
            return no ?? ok({'saved': (body['prices'] as Map).length});
          }
          got.add(r.url);
          final q = r.url.queryParameters;
          if (q.containsKey('enter')) return ok({'date': ago(0), 'photo': null, 'items': q['enter'] == 'shop' ? form : [field(1, 'Tomato', last: {'min': '650', 'max': '800'})]});
          if (q.containsKey('item')) {
            return ok({
              'history': {
                'shop': [
                  for (final (d, v) in [(20, 120), (7, 110), (0, 100)]) {'date': ago(d), 'range': '$v', 'middle': v},
                ],
                'whole': [],
              },
            });
          }
          if (r.url.path.endsWith('auth.php')) return ok({'user': user, 'donor': null, 'listings': [], 'claims': [], 'jobs': [], 'notices': [], 'blood': [], 'blood_for_me': []});
          return ok(lists);
        }),
      );

  void big(WidgetTester t) {
    t.view.physicalSize = const Size(800, 3000);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
  }

  String plain(String s) => s.replaceAll(RegExp('[\u2066-\u2069]'), '');
  Finder says(String s) => find.byWidgetPredicate((w) => w is Text && plain(w.data ?? w.textSpan?.toPlainText() ?? '').contains(s));

  setUp(() {
    got.clear();
    sent.clear();
    refuse = null;
    online = true;
    SharedPreferences.setMockInitialValues({});
    lists = {
      'shop': {'date': ago(0), 'share': 'text', 'items': [price(1, 'Tomato', '90 – 110', 0, change: -10), price(2, 'Garlic', '420', 2), price(3, 'Apples', '270', 0, change: 5, group: 'fruit')]},
      'whole': {'date': ago(3), 'share': 'text', 'items': [price(1, 'Tomato', '650 – 800', 3, change: 0, unit: '10 kg crate')]},
      'photo': {'date': ago(0), 'file': 'a.jpg'},
    };
    form = [field(1, 'Tomato', last: {'min': '100', 'max': '120'}), field(2, 'Onion', saved: {'min': '1,070', 'max': ''}), field(3, 'Ginger')];
    user = {'id': 1, 'name': 'H', 'email': 'h@example.com', 'area': 'A', 'phone': '1', 'uses': [], 'is_admin': false, 'rates_helper': false};
  });

  Widget tab(DisApiClient a) => MaterialApp(home: Scaffold(body: RatesTab(api: a, isUr: false)));

  testWidgets('both lists with their true age, changes, search and the item page', (t) async {
    big(t);
    await t.pumpWidget(tab(api()));
    await t.pumpAndSettle();
    expect(got.single.query, 'lists=1');
    for (final s in ['Updated today', 'Rs 90 – 110', '▼ Down Rs 10', '▲ Up Rs 5', 'per kg · 2 days ago', 'First price', 'See the list of Today', 'Fruit']) {
      expect(says(s), findsOneWidget, reason: s);
    }
    expect(says('days old'), findsNothing);
    await t.enterText(find.byType(TextField), 'اردو gar');
    await t.pump();
    expect([says('Garlic').evaluate().length, says('Apples').evaluate().length], [1, 0]);
    await t.enterText(find.byType(TextField), '');
    await t.tap(find.text('Sabzi Mandi (wholesale)'));
    await t.pumpAndSettle();
    expect(says('These rates are 3 days old'), findsOneWidget);
    expect(says('per 10 kg crate'), findsOneWidget);
    await t.tap(find.text('Tomato'));
    await t.pumpAndSettle();
    expect([says('Rs 90 – 110').evaluate().length, says('Rs 650 – 800').evaluate().length, find.byType(RateChart).evaluate().length], [1, 1, 1]);
    await t.tap(find.text('See the numbers'));
    await t.pumpAndSettle();
    expect(says('Rs 120'), findsOneWidget);
  });

  testWidgets('a copy saved on the phone gets old: no price after 7 days, on the page or at home', (t) async {
    big(t);
    for (final list in ['shop', 'whole']) {
      for (final i in lists[list]['items'] as List) {
        i['date'] = ago(8);
      }
      lists[list]['date'] = ago(8);
    }
    (lists['shop']['items'] as List).first['date'] = ago(7);
    lists['shop']['date'] = ago(7);
    SharedPreferences.setMockInitialValues({'dis_cache_v1_rates': jsonEncode({'ts': 1, 'data': lists})});
    online = false;
    await t.pumpWidget(tab(api()));
    await t.pumpAndSettle();
    expect([says('Offline').evaluate().length, says('7 days old').evaluate().length, says('Garlic').evaluate().length], [1, 1, 0]);
    await t.tap(find.text('Sabzi Mandi (wholesale)'));
    await t.pumpAndSettle();
    expect(says('No new rates since'), findsOneWidget);
    expect(says('650'), findsNothing);
    var h = homeRates(lists);
    expect([h.items.length, homeRatesTitle(h.date!, false).startsWith('Mandi rates, ')], [1, true]);
    lists['shop']['items'] = [];
    h = homeRates(lists);
    expect([h.date, h.items, homeRates(null).date], [null, [], null]);
    expect(homeRatesTitle(ago(0), false), 'Today\'s mandi rates');
  });

  testWidgets('a helper enters rates: only changes are sent, a large change is asked, nothing typed is lost', (t) async {
    big(t);
    await t.pumpWidget(MaterialApp(home: Builder(builder: (c) => TextButton(onPressed: () => Navigator.of(c).push(MaterialPageRoute(builder: (_) => EnterRatesScreen(api: api(), isUr: false))), child: const Text('go')))));
    await t.tap(find.text('go'));
    await t.pumpAndSettle();
    await t.tap(find.text('Save rates'));
    await t.pump();
    expect(says('Nothing was changed'), findsOneWidget);
    Future<void> type(int box, String v) => t.enterText(find.byType(TextField).at(box), v);
    await type(0, '900');
    await type(4, '55');
    refuse = http.Response.bytes(utf8.encode(jsonEncode({'ok': false, 'error': 'Some prices changed a lot.', 'doubt': {'1': {'name': 'Tomato', 'was': '100 – 120', 'now': '900'}}})), 422, headers: _json);
    await t.tap(find.text('Save rates'));
    await t.pumpAndSettle();
    expect(sent.single, {
      'date': ago(0), 'list': 'shop',
      'prices': {'1': {'min': '900', 'max': '', 'was': '|'}, '3': {'min': '55', 'max': '', 'was': '|'}},
    });
    expect(says('It was Rs 100 – 120, now Rs 900'), findsOneWidget);
    await t.tap(find.byType(CheckboxListTile));
    await t.pump();
    await type(0, '950');
    await t.pump();
    expect(t.widget<CheckboxListTile>(find.byType(CheckboxListTile)).value, false, reason: 'a new price needs a new yes');
    await t.tap(find.byType(CheckboxListTile));
    // the other list has its own prices; what was typed here stays
    await t.tap(find.text('Sabzi Mandi (wholesale)'));
    await t.pumpAndSettle();
    await t.tap(find.text('Same as last'));
    await t.pump();
    expect([find.text('650').evaluate().length, find.text('800').evaluate().length], [1, 1]);
    await t.tap(find.text('Shop prices'));
    await t.pumpAndSettle();
    expect(find.text('950'), findsOneWidget);
    form = [field(1, 'Tomato', saved: {'min': '950', 'max': ''}), field(2, 'Onion', saved: {'min': '1,070', 'max': ''}), field(3, 'Ginger', saved: {'min': '55', 'max': ''})];
    await t.tap(find.text('Save rates'));
    await t.pumpAndSettle();
    expect((sent.last['prices'] as Map)['1'], {'min': '950', 'max': '', 'was': '|', 'sure': '1'});
    expect(says('Prices changed: 2'), findsOneWidget);
    expect(find.byType(CheckboxListTile), findsNothing);
    // the wholesale prices are still not saved
    await t.binding.handlePopRoute();
    await t.pumpAndSettle();
    expect(find.text('Leave without saving?'), findsOneWidget);
    await t.tap(find.text('Stay'));
    await t.pumpAndSettle();
    await t.binding.handlePopRoute();
    await t.pumpAndSettle();
    await t.tap(find.text('Leave'));
    await t.pumpAndSettle();
    expect(find.text('go'), findsOneWidget);
  });

  testWidgets('only helpers and admins see "Enter rates"', (t) async {
    big(t);
    for (final (helper, admin, n) in [(false, false, 0), (true, false, 1), (false, true, 1)]) {
      user['rates_helper'] = helper;
      user['is_admin'] = admin;
      await t.pumpWidget(MaterialApp(home: AccountScreen(key: UniqueKey(), api: api(), categories: const [], isUr: false, onAuthChanged: () {})));
      await t.pumpAndSettle();
      expect(find.text('Enter rates').evaluate().length, n);
    }
  });

  test('chart steps are round and hold every price', () {
    for (final v in [[100.0, 125.0], [725.0, 900.0], [60.0, 60.0], [0.5, 0.9], [4000.0, 95000.0]]) {
      final s = chartScale(v);
      expect(s.low <= v.first && s.high >= v.last && s.high > s.low, true, reason: '$v $s');
      expect((s.high - s.low) / s.step, lessThanOrEqualTo(5.01), reason: '$v $s');
    }
    expect(chartScale([100, 125]).step, 10);
  });
}
