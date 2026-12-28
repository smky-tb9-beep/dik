import 'dart:async';
import 'dart:convert';
import 'package:dis_mobile/screens/calendar_screen.dart';
import 'package:dis_mobile/screens/notices_screen.dart';
import 'package:dis_mobile/screens/ramadan_screen.dart';
import 'package:dis_mobile/services/api_client.dart';
import 'package:dis_mobile/widgets/entry_form.dart';
import 'package:dis_mobile/widgets/status_dot.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

String inDays(int n) => isoDate(pakistanNow().add(Duration(days: n)));

void main() {
  final got = <Uri>[];
  var online = true;
  var ramadan = <String, dynamic>{};
  Completer<void>? hold; // keeps the answer for the next month waiting
  final today = inDays(0), thisMonth = today.substring(0, 7);
  final next = isoDate(DateTime.utc(int.parse(today.substring(0, 4)), int.parse(today.substring(5, 7)) + 1)).substring(0, 7);

  Map<String, dynamic> month(String ym, bool ur) {
    final n = DateTime.utc(int.parse(ym.substring(0, 4)), int.parse(ym.substring(5, 7)) + 1, 0).day;
    return {
      'month': ym, 'title': monthName(ym, ur), 'hijri': ur ? 'رجب 1448' : 'Rajab 1448 of $ym', 'today': today, //
      'days': [
        for (var d = 1; d <= n; d++)
          {
            'date': '$ym-${'$d'.padLeft(2, '0')}', 'hijri_day': d, 'hijri': ur ? '$d رجب 1448' : '$d Rajab 1448', 'tag': 'expected', //
            'islamic': d == 10 ? 'Test Islamic day' : null,
            'holidays': [if (d == 10) 'Test holiday'],
            'events': [if (d == 11) {'id': 7, 'title': 'Book fair', 'when': 'Today, 10am', 'place': 'Town Hall'}],
          },
      ],
      'coming': [
        {'name': 'Gone day', 'date': inDays(-1), 'days': 0, 'tag': null},
        {'name': 'Eid ul-Fitr', 'date': inDays(5), 'days': 9, 'tag': 'expected'},
      ],
    };
  }

  List<Map<String, dynamic>> rows(String sehri, {int before = 12, String iftar = '23:59'}) =>
      [for (var i = 0; i < 30; i++) {'day': i + 1, 'date': inDays(i - before), 'sehri': sehri, 'iftar': iftar}];

  DisApiClient api([String lang = 'en']) => DisApiClient(
        baseUrl: 'http://test/api/v1',
        lang: lang,
        client: MockClient((r) async {
          got.add(r.url);
          if (!online) throw http.ClientException('offline');
          http.Response ok(Object? d) => http.Response.bytes(utf8.encode(jsonEncode({'ok': true, 'data': d})), 200, headers: {'content-type': 'application/json; charset=utf-8'});
          final q = r.url.queryParameters;
          if (r.url.path.endsWith('notices.php')) {
            return ok({'notice': {'id': 7, 'title': 'Book fair', 'type': 'event', 'body': 'All welcome', 'starts_at': '${inDays(1)} 10:00', 'ends_at': '${inDays(1)} 12:00', 'expires_at': inDays(1)}});
          }
          if (q.containsKey('ramadan')) return ok(ramadan);
          if (q['m'] == next && hold != null) await hold!.future;
          return ok(month(q['m']!, lang == 'ur'));
        }),
      );

  String plain(String s) => s.replaceAll(RegExp('[\u2066-\u2069]'), '');
  Finder says(String s) => find.byWidgetPredicate((w) => w is Text && plain(w.data ?? w.textSpan?.toPlainText() ?? '').contains(s));
  Finder day(int d) => find.byKey(ValueKey('$thisMonth-${'$d'.padLeft(2, '0')}'));
  void size(WidgetTester t, [double w = 800, double h = 3000]) {
    t.view.physicalSize = Size(w, h);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
  }

  Widget app(Widget home, {bool ur = false, double text = 1}) => MaterialApp(
        home: home,
        builder: (c, w) => MediaQuery(
          data: MediaQuery.of(c).copyWith(textScaler: TextScaler.linear(text)),
          child: Directionality(textDirection: ur ? TextDirection.rtl : TextDirection.ltr, child: w!),
        ),
      );
  Widget cal({bool ur = false, bool open = false}) => CalendarScreen(key: UniqueKey(), api: api(ur ? 'ur' : 'en'), isUr: ur, ramadanOpen: open);
  Widget ram({bool ur = false}) => RamadanScreen(key: UniqueKey(), api: api(ur ? 'ur' : 'en'), isUr: ur);

  setUp(() {
    got.clear();
    online = true;
    hold = null;
    SharedPreferences.setMockInitialValues({});
    ramadan = {
      'open': true, 'year': 1448, 'starts': inDays(-12), 'ends': inDays(18), 'confirmed': true, //
      'tables': {'hanafi': rows('05:32'), 'jafaria': rows('05:17'), 'ahle_hadith': rows('05:32')},
    };
  });

  testWidgets('a tapped day opens its details, an event opens its notice, coming days count from today', (t) async {
    size(t);
    await t.pumpWidget(app(cal()));
    await t.pumpAndSettle();
    expect(got.single.query, 'm=$thisMonth');
    expect([says('In 5 days').evaluate().length, says('Gone day').evaluate().length, says('Ramadan times').evaluate().length], [1, 0, 0]);
    await t.tap(day(10));
    await t.pump();
    for (final s in ['10 Rajab 1448', 'Test Islamic day', 'Test holiday']) {
      expect(says(s), findsOneWidget, reason: s);
    }
    await t.tap(day(11));
    await t.pump();
    expect(says('Today, 10am · Town Hall'), findsOneWidget);
    await t.tap(find.text('Book fair'));
    await t.pumpAndSettle();
    expect(find.byType(NoticeScreen), findsOneWidget);
    expect(got.last.query, 'id=7');
  });

  testWidgets('months change, and a late answer for another month is ignored', (t) async {
    size(t);
    hold = Completer();
    await t.pumpWidget(app(cal()));
    await t.pumpAndSettle();
    await t.tap(find.byTooltip('Next month'));
    await t.pump();
    await t.tap(find.byTooltip('Previous month'));
    await t.pump(const Duration(milliseconds: 50));
    hold!.complete();
    await t.pump(const Duration(milliseconds: 50));
    expect([says('Rajab 1448 of $thisMonth').evaluate().length, says('Rajab 1448 of $next').evaluate().length], [1, 0]);
    await t.tap(find.byTooltip('Next month'));
    await t.pumpAndSettle();
    expect(says('Rajab 1448 of $next'), findsOneWidget);
  });

  testWidgets('without internet the saved month opens in its own language and says so', (t) async {
    size(t);
    await t.pumpWidget(app(cal()));
    await t.pumpAndSettle();
    expect(says('Saved copy'), findsNothing);
    online = false;
    await t.pumpWidget(app(cal()));
    await t.pumpAndSettle();
    expect([says('Saved copy').evaluate().length, says('Rajab 1448 of $thisMonth').evaluate().length], [1, 1]);
    await t.pumpWidget(app(cal(ur: true), ur: true));
    await t.pumpAndSettle();
    expect([says('انٹرنیٹ نہیں ہے').evaluate().length, says('Rajab').evaluate().length], [1, 0]);
  });

  testWidgets('a day saved on another date does not say today', (t) async {
    size(t);
    await t.pumpWidget(app(cal()));
    await t.pumpAndSettle();
    final p = await SharedPreferences.getInstance();
    final k = p.getKeys().firstWhere((k) => k.contains('calendar_en'));
    final saved = jsonDecode(p.getString(k)!) as Map;
    (saved['data'] as Map)['today'] = inDays(-1);
    await p.setString(k, jsonEncode(saved));
    online = false;
    await t.pumpWidget(app(cal()));
    await t.pumpAndSettle();
    await t.tap(day(11));
    await t.pump();
    expect([says('Book fair').evaluate().length, says('Today, 10am').evaluate().length, says('Town Hall').evaluate().length], [1, 0, 1]);
  });

  test('what comes next: sehri, iftar, tomorrow, and nothing after the last iftar', () {
    final r = [
      {'day': 29, 'date': '2027-03-08', 'sehri': '05:15', 'iftar': '18:19'},
      {'day': 30, 'date': '2027-03-09', 'sehri': '05:14', 'iftar': '18:20'},
    ];
    (String, int)? at(String s) => fastNext(r, DateTime.parse('${s}Z'));
    expect(at('2027-03-08 00:00'), ('sehri', 315));
    expect(at('2027-03-08 05:15'), ('iftar', 784));
    expect(at('2027-03-08 18:19'), ('sehri', 655));
    expect(at('2027-03-09 18:20'), null);
    expect(at('2027-03-07 12:00'), null);
  });

  testWidgets('Ramadan uses the fiqh of the Prayer screen and remembers a new choice', (t) async {
    size(t);
    SharedPreferences.setMockInitialValues({'dis_fiqh': 'jafaria'});
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    expect([says('5:17am').evaluate().length, says('5:32am').evaluate().length], [31, 0]);
    expect([says('Today, 13 Ramadan').evaluate().length, says('Calculated times').evaluate().length], [1, 1]);
    await t.tap(find.text('Hanafi'));
    await t.pumpAndSettle();
    expect(says('5:32am'), findsNWidgets(31));
    expect((await SharedPreferences.getInstance()).getString('dis_fiqh'), 'hanafi');
    await t.pumpWidget(const SizedBox());
  });

  testWidgets('after iftar the card shows tomorrow; no Eid before the moon is confirmed', (t) async {
    size(t);
    final late = rows('05:32', iftar: '00:00');
    late[13]['sehri'] = '05:31';
    ramadan = {...ramadan, 'tables': {'hanafi': late}};
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    expect([says('Tomorrow, 14 Ramadan').evaluate().length, says('5:31am').evaluate().length], [1, 2]);
    final long = [...rows('05:32', before: 30), {'day': null, 'date': inDays(0), 'sehri': '05:14', 'iftar': '23:59'}];
    ramadan = {'open': true, 'year': 1448, 'starts': inDays(-30), 'ends': inDays(0), 'confirmed': false, 'eid': false, 'eid_confirmed': false, 'tables': {'hanafi': long}};
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    expect([says('Eid Mubarak').evaluate().length, says('5:14am').evaluate().length, says('depends on the moon').evaluate().length], [0, 2, 1]);
    ramadan = {...ramadan, 'confirmed': true, 'eid': true, 'tables': {'hanafi': rows('05:32', before: 30)}};
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    expect(says('Eid Mubarak'), findsOneWidget);
    await t.pumpWidget(const SizedBox());
  });

  testWidgets('missing times are never guessed; the saved copy is used only for the same Ramadan', (t) async {
    size(t);
    final whole = ramadan;
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    ramadan = {...whole, 'tables': {'hanafi': null, 'jafaria': null, 'ahle_hadith': null}};
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    expect([says('5:32am').evaluate().length, says('Saved copy').evaluate().length], [31, 1]);
    ramadan = {...ramadan, 'starts': inDays(-11)};
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    expect([says('5:32am').evaluate().length, says('not available right now').evaluate().length], [0, 1]);
    online = false;
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    expect([says('5:32am').evaluate().length, says('Saved copy').evaluate().length], [31, 1]);
    await t.pumpWidget(const SizedBox());
  });

  testWidgets('before the times open, the expected date; after Eid, no old table', (t) async {
    size(t);
    ramadan = {'open': false, 'year': 1448, 'starts': inDays(42), 'ends': inDays(72), 'confirmed': false, 'tables': {'hanafi': null}};
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    expect(says('Ramadan is expected around'), findsOneWidget);
    ramadan = {'open': true, 'year': 1448, 'starts': inDays(-31), 'ends': inDays(-1), 'confirmed': true, 'tables': {'hanafi': rows('05:32', before: 31)}};
    await t.pumpWidget(app(ram()));
    await t.pumpAndSettle();
    expect(says('5:32am'), findsNothing);
    await t.pumpWidget(const SizedBox());
  });

  testWidgets('the calendar shows the fast of a Ramadan day', (t) async {
    size(t);
    await t.pumpWidget(app(cal(open: true)));
    await t.pumpAndSettle();
    expect([says('Sehri ends 5:32am').evaluate().length, says('Iftar 11:59pm').evaluate().length, says('Ramadan times').evaluate().length], [1, 1, 1]);
  });

  for (final ur in [false, true]) {
    testWidgets('fits a small phone with large text, ${ur ? 'Urdu' : 'English'}', (t) async {
      size(t, 320, 4000);
      await t.pumpWidget(app(cal(ur: ur, open: true), ur: ur, text: 1.6));
      await t.pumpAndSettle();
      final a = t.getCenter(day(1)), b = t.getCenter(day(2));
      if (a.dy == b.dy) expect(a.dx > b.dx, ur);
      await t.pumpWidget(app(ram(ur: ur), ur: ur, text: 1.6));
      await t.pumpAndSettle();
      expect(t.takeException(), isNull);
      await t.pumpWidget(const SizedBox());
    });
  }
}
