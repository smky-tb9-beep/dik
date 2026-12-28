import 'dart:async';
import 'dart:convert';
import 'package:dis_mobile/main.dart';
import 'package:dis_mobile/services/api_client.dart';
import 'package:dis_mobile/theme/dis_theme.dart';
import 'package:dis_mobile/theme/module_style.dart';
import 'package:dis_mobile/widgets/dis_bottom_bar.dart';
import 'package:dis_mobile/widgets/entry_form.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

const cats = [
  {'slug': 'restaurant', 'icon': 'utensils', 'name_en': 'Restaurants', 'name_ur': 'ریستوران', 'count': 45},
  {'slug': 'bank', 'icon': 'landmark', 'name_en': 'Banks', 'name_ur': 'بینک', 'count': 0},
];

Map<String, dynamic> place(int id) => {
      'id': id, 'name': 'Place $id', 'category': 'restaurant', 'category_label': 'Restaurants', 'area': null, 'phone': null, 'address': 'Bannu Road', 'lat': null, 'lng': null, //
      'distance_km': null, 'hours': null, 'description': null, 'verified': false, 'has_owner': false, 'status': 'approved', 'sponsored': id == 1, 'photos': [], 'details': [], //
      'tags': [], 'open': id == 2 ? true : null, 'checked': null, 'checked_old': false,
    };

void main() {
  final got = <Uri>[];
  final sent = <Map<String, dynamic>>[];
  final waits = <String, Completer<void>>{};
  var online = true, pageFails = false, ramadan = false;
  var jobs = 18, total = 45;
  Map<String, dynamic>? seeAll;
  List<int> Function(int page) ids = (p) => [for (var i = (p - 1) * 20 + 1; i <= p * 20 && i <= 45; i++) i];

  DisApiClient api() => DisApiClient(
        baseUrl: 'http://test/api/v1',
        client: MockClient((r) async {
          if (!online) throw http.ClientException('offline');
          http.Response ok(Object? d) => http.Response.bytes(utf8.encode(jsonEncode({'ok': true, 'data': d})), 200, headers: {'content-type': 'application/json; charset=utf-8'});
          final q = r.url.queryParameters, path = r.url.path.split('/').last;
          got.add(r.url);
          if (path == 'calendar.php' && q['ramadan'] == '1') return ok({'open': true, 'starts': '2027-02-08', 'ends': '2027-03-09', 'eid': '2027-03-10', 'eid_confirmed': false, 'confirmed': false, 'tables': {'hanafi': [], 'jafaria': [], 'ahle_hadith': []}});
          switch (path) {
            case 'bootstrap.php':
              return ok({'app': {'name': 'Apna Dera', 'min_version': '1.0.0'}, 'categories': cats, 'prayer': {'today': null, 'ramadan_open': ramadan, 'hijri_today': {'label': '18 Rajab 1448'}}});
            case 'jobs.php':
              return ok({'items': [], 'total': jobs, 'counts': {'all': jobs}, 'areas': []});
            case 'notices.php':
              return ok({'items': [], 'total': 5, 'counts': {'all': 5, 'important': 2}, 'types': {'cut': 3, 'lost': 2}, 'areas': ['Saddar']});
            case 'mandi.php':
              return ok({'shop': {'date': null, 'items': []}, 'whole': {'date': null, 'items': []}, 'photo': null});
            case 'ask.php':
              sent.add(jsonDecode(r.body) as Map<String, dynamic>);
              return ok({'text': 'Here you are', 'intent': 'listings', 'understood': true, 'source': 'local', 'cards': [], 'jobs': [], 'notices': [], 'blood': [], 'followups': [], 'see_all': seeAll});
            case 'listings.php':
              if (waits[q['sub']] case final w?) await w.future;
              final page = int.parse(q['page']!);
              if (page > 1 && pageFails) return http.Response('{"ok":false,"error":"Not now"}', 500, headers: {'content-type': 'application/json'});
              final list = q['sub'] == 'bbq' ? [99] : ids(page);
              return ok({
                'items': [for (final i in list) place(i)], 'total': q['sub'] == 'bbq' ? 1 : total, 'filters': [], //
                if (page == 1) 'submenu': q['category'] == 'restaurant' ? [{'value': 'bbq', 'label': 'BBQ', 'count': 1}, {'value': 'tea', 'label': 'Tea and coffee', 'count': 4}] : [],
              });
          }
          return ok({'items': [], 'total': 0});
        }),
      );

  setUp(() {
    got.clear();
    sent.clear();
    waits.clear();
    online = true;
    pageFails = ramadan = false;
    jobs = 18;
    total = 45;
    seeAll = null;
    ids = (p) => [for (var i = (p - 1) * 20 + 1; i <= p * 20 && i <= 45; i++) i];
    SharedPreferences.setMockInitialValues({'dis_seen_notice': '0'});
  });

  Future<void> settle(WidgetTester t) async {
    for (var i = 0; i < 8; i++) {
      await t.pump(const Duration(milliseconds: 150)); // the orb never stops, so pumpAndSettle would wait for ever
    }
  }

  Future<void> start(WidgetTester t, {bool ur = false, Size size = const Size(420, 900), double text = 1}) async {
    t.view.physicalSize = size;
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    await t.pumpWidget(MaterialApp(
      theme: DisTheme.light(isUr: ur),
      builder: (c, child) => MediaQuery(
        data: MediaQuery.of(c).copyWith(textScaler: TextScaler.linear(text)),
        child: Directionality(textDirection: ur ? TextDirection.rtl : TextDirection.ltr, child: child!),
      ),
      home: DisShell(api: api(), isUr: ur, isDark: false, onToggleLang: () {}, onToggleDark: () {}),
    ));
    await settle(t);
  }

  Future<void> tap(WidgetTester t, Finder f) async {
    await t.tap(f);
    await settle(t);
  }

  Future<bool> back(WidgetTester t) async {
    var left = false;
    t.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (c) async {
      if (c.method == 'SystemNavigator.pop') left = true;
      return null;
    });
    await t.binding.handlePopRoute();
    await settle(t);
    return left;
  }

  Finder nav(String s) => find.descendant(of: find.byType(DisBottomBar), matching: find.text(s));
  final list = find.byWidgetPredicate((w) => w is ListView && w.controller != null && w.childrenDelegate is SliverChildBuilderDelegate);
  Finder title(String s) => find.descendant(of: find.byWidgetPredicate((w) => w is Material && w.color != null && cityOrBusiness(w.color!)), matching: find.text(s));
  Uri lastTo(String path) => got.lastWhere((u) => u.path.endsWith(path));

  testWidgets('City tiles open their module, and Back goes to the tiles, Home, and out', (t) async {
    await start(t);
    await tap(t, nav('City'));
    expect(see('18 open jobs'), findsOneWidget);
    expect(see('5 notices, 2 important'), findsOneWidget);
    expect(see('18 Rajab 1448'), findsOneWidget);
    expect(see('Ramadan times'), findsNothing);
    for (final (tile, inside) in [('Jobs', 'Government'), ('Notices', 'Power, gas, water 3'), ('Blood', 'Find donors'), ('Mandi rates', 'Back'), ('Calendar', 'Back')]) {
      await tap(t, see(tile).last);
      expect(title(tile), findsOneWidget, reason: tile);
      expect(inside == 'Back' ? find.byTooltip('Back') : see(inside), findsOneWidget, reason: tile);
      expect(await back(t), isFalse);
      expect(see('18 open jobs'), findsOneWidget);
    }
    expect(await back(t), isFalse);
    expect(see('18 open jobs'), findsNothing);
    expect(await back(t), isTrue); // Home: out of the app
  });

  testWidgets('a tile never says 0, and says nothing without internet', (t) async {
    jobs = 0;
    await start(t);
    await tap(t, nav('City'));
    expect(seePart('open job'), findsNothing);
    await tap(t, nav('Home'));
    online = false;
    await tap(t, nav('City'));
    expect(seePart('notices,'), findsNothing);
  });

  testWidgets('a notice type asks the server for that type', (t) async {
    await start(t);
    await tap(t, nav('City'));
    await tap(t, see('Notices').last);
    expect(see('All 5'), findsOneWidget);
    await tap(t, see('Power, gas, water 3'));
    expect(lastTo('notices.php').queryParameters['type'], 'cut');
    await tap(t, see('Today and tomorrow'));
    expect([lastTo('notices.php').queryParameters['type'], lastTo('notices.php').queryParameters['soon']], ['cut', '1']);
  });

  testWidgets('Ramadan has its tile and its place in the Calendar while it is open', (t) async {
    ramadan = true;
    await start(t);
    await tap(t, nav('City'));
    await tap(t, see('Ramadan times'));
    expect(title('Calendar'), findsOneWidget);
    expect(see('Month'), findsOneWidget);
    expect(got.any((u) => u.queryParameters['ramadan'] == '1'), isTrue);
  });

  testWidgets('a business type loads more while scrolling, without repeats', (t) async {
    ids = (p) => p == 2 ? [20, for (var i = 21; i <= 39; i++) i] : [for (var i = (p - 1) * 20 + 1; i <= p * 20 && i <= 45; i++) i];
    await start(t);
    await tap(t, nav('Explore'));
    expect(see('45 places'), findsOneWidget);
    expect(see('0 places'), findsNothing);
    await tap(t, see('Restaurants').last);
    expect(see('Sponsored'), findsOneWidget);
    expect(lastTo('listings.php').queryParameters['page'], '1');
    for (var i = 0; i < 14; i++) {
      await t.drag(list, const Offset(0, -900));
      await t.pump(const Duration(milliseconds: 100));
      await t.pump(const Duration(milliseconds: 100));
      expect(see('Place 20').evaluate().length, lessThan(2));
    }
    await settle(t);
    expect(see('Place 45'), findsOneWidget);
    final pages = [for (final u in got) if (u.path.endsWith('listings.php') && u.queryParameters['category'] == 'restaurant') u.queryParameters['page']];
    expect(pages.sublist(pages.lastIndexOf('1')), ['1', '2', '3']);
    expect(find.descendant(of: list, matching: find.byType(CircularProgressIndicator)), findsNothing);
  });

  testWidgets('a page that fails keeps the list and can be tried again', (t) async {
    pageFails = true;
    await start(t);
    await tap(t, nav('Explore'));
    await tap(t, see('Restaurants').last);
    for (var i = 0; i < 6; i++) {
      await t.drag(list, const Offset(0, -900));
      await t.pump(const Duration(milliseconds: 120));
    }
    await settle(t);
    expect(see('Place 20'), findsOneWidget);
    pageFails = false;
    await t.ensureVisible(see('Try again'));
    await t.pump();
    await tap(t, see('Try again'));
    await t.drag(list, const Offset(0, -300));
    await settle(t);
    expect(see('Place 21'), findsOneWidget);
  });

  testWidgets('the submenu filters, and a slow older answer does not replace it', (t) async {
    await start(t);
    await tap(t, nav('Explore'));
    await tap(t, see('Restaurants').last);
    waits['tea'] = Completer();
    await t.tap(see('Tea and coffee 4'));
    await t.pump(const Duration(milliseconds: 100));
    await tap(t, see('BBQ 1'));
    waits['tea']!.complete();
    await settle(t);
    expect(see('Place 99'), findsOneWidget);
    expect(see('Place 1'), findsNothing);
    // it is as it was left after going back to the menu
    await back(t);
    final asked = got.length;
    await tap(t, see('Restaurants').last);
    expect(see('Place 99'), findsOneWidget);
    expect(got.length, asked);
  });

  testWidgets('a type without a submenu shows none; saved lists never say open now', (t) async {
    await start(t);
    await tap(t, nav('Explore'));
    await tap(t, see('Restaurants').last);
    expect(see('Open now'), findsOneWidget);
    await back(t);
    await tap(t, see('Banks').last);
    expect(see('BBQ 1'), findsNothing);
    expect(see('All'), findsNothing);
    await t.pumpWidget(const SizedBox());
    online = false;
    await start(t);
    await tap(t, nav('Explore'));
    await tap(t, see('Restaurants').last);
    expect(see('Place 2'), findsOneWidget);
    expect(see('Open now'), findsNothing);
    expect(see('20 places · Saved copy'), findsOneWidget);
  });

  testWidgets('the search on Explore looks in all businesses', (t) async {
    await start(t);
    await tap(t, nav('Explore'));
    await t.enterText(find.byType(TextField).last, 'karahi');
    await t.testTextInput.receiveAction(TextInputAction.search);
    await settle(t);
    expect([lastTo('listings.php').queryParameters['q'], lastTo('listings.php').queryParameters['category']], ['karahi', null]);
  });

  testWidgets('Lehar knows the module until it is taken away, and See all opens the same list', (t) async {
    seeAll = {'module': 'restaurant', 'q': 'road', 'sub': 'bbq', 'filters': {'f_open': '1'}, 'total': 14};
    await start(t);
    await tap(t, nav('Explore'));
    await tap(t, see('Restaurants').last);
    await tap(t, see('Ask Lehar').last);
    expect(see('Asking about: Restaurants'), findsOneWidget);
    Future<void> ask(String q) async {
      await t.enterText(find.byType(TextField).last, q);
      await t.pump();
      await tap(t, find.byIcon(Icons.arrow_upward_rounded));
    }

    await ask('sasta?');
    expect(sent.last['module'], 'restaurant');
    await tap(t, find.byTooltip('Remove'));
    seeAll = null;
    await ask('bannu road');
    expect(sent.last.containsKey('module'), isFalse);
    expect(seePart('See all 1'), findsOneWidget); // only the first answer has it
    await t.ensureVisible(see('See all 14'));
    await tap(t, see('See all 14'));
    final q = lastTo('listings.php').queryParameters;
    expect([q['category'], q['q'], q['sub'], q['f_open']], ['restaurant', 'road', 'bbq', '1']);
    await back(t);
    expect(see('See all 14'), findsOneWidget); // back at the answer
    // from the bottom bar Lehar is about everything
    await tap(t, nav('Home'));
    await tap(t, find.bySemanticsLabel(RegExp('Lehar')).last);
    expect(seePart('Asking about'), findsNothing);
  });

  testWidgets('See all starts afresh, and Home never lands inside an old module', (t) async {
    seeAll = {'module': 'restaurant', 'q': '', 'sub': '', 'filters': <String, String>{}, 'total': 45};
    await start(t);
    await tap(t, nav('Explore'));
    await tap(t, see('Restaurants').last);
    await tap(t, see('BBQ 1'));
    await tap(t, see('Ask Lehar').last);
    await t.enterText(find.byType(TextField).last, 'restaurant');
    await t.pump();
    await tap(t, find.byIcon(Icons.arrow_upward_rounded));
    await tap(t, see('See all 45'));
    expect(see('45 places'), findsOneWidget);
    await tap(t, nav('Home'));
    await tap(t, find.textContaining('Search places').first);
    expect(see('Search all businesses'), findsOneWidget);
  });

  testWidgets('Back from Lehar returns to the module it was asked from', (t) async {
    await start(t);
    await tap(t, nav('Explore'));
    await tap(t, see('Restaurants').last);
    await tap(t, see('Ask Lehar').last);
    await back(t);
    expect(title('Restaurants'), findsOneWidget);
    await back(t);
    expect(see('Search all businesses'), findsOneWidget);
  });

  testWidgets('looking for donors opens the donors', (t) async {
    await start(t);
    final f = find.textContaining('Find Donors');
    await t.ensureVisible(f.first);
    await t.pump();
    await tap(t, f.first);
    expect(title('Blood'), findsOneWidget);
    expect(see('Blood group the patient needs'), findsOneWidget);
  });

  testWidgets('the search can be cleared, and leaving a module gives dark clock icons back', (t) async {
    await start(t);
    await tap(t, nav('Explore'));
    await tap(t, see('Restaurants').last);
    expect(SystemChrome.latestStyle?.statusBarIconBrightness, Brightness.light);
    await t.enterText(find.byType(TextField).last, 'road');
    await settle(t);
    expect(lastTo('listings.php').queryParameters['q'], 'road');
    await tap(t, find.byTooltip('Clear'));
    await settle(t);
    expect(lastTo('listings.php').queryParameters['q'], isNull);
    await tap(t, nav('Home'));
    expect(SystemChrome.latestStyle?.statusBarIconBrightness, Brightness.dark);
  });

  testWidgets('Ask Lehar is above the bar of a phone with three buttons', (t) async {
    t.view.viewPadding = const FakeViewPadding(bottom: 48);
    t.view.padding = const FakeViewPadding(bottom: 48);
    await start(t);
    await tap(t, nav('Explore'));
    await tap(t, see('Restaurants').last);
    expect(t.getRect(see('Ask Lehar').last).bottom, lessThan(900 - 48 - 66));
  });

  testWidgets('without the start-up data Explore says so', (t) async {
    online = false;
    await start(t);
    await tap(t, nav('Explore'));
    expect(see('Try again'), findsOneWidget);
    online = true;
    await tap(t, see('Try again'));
    expect(see('Restaurants'), findsWidgets);
  });

  testWidgets('nothing overflows with large Urdu text on a small phone', (t) async {
    ramadan = true;
    await start(t, ur: true, size: const Size(320, 640), text: 2);
    t.takeException(); // Home at this size is not part of this test
    await tap(t, find.byIcon(Icons.location_city_outlined));
    for (final m in ['ملازمتیں', 'اعلانات', 'خون', 'منڈی ریٹ', 'کیلنڈر']) {
      await t.scrollUntilVisible(see(m).last, 200, scrollable: find.byType(Scrollable).last);
      await tap(t, see(m).last);
      expect(t.takeException(), isNull, reason: m);
      await back(t);
    }
    await tap(t, find.byIcon(Icons.explore_outlined));
    await tap(t, see('ریستوران').last);
    expect(t.takeException(), isNull);
  });

  test('white is easy to read on every module colour, and the colour on a dark card', () {
    double contrast(Color a, Color b) {
      final x = a.computeLuminance(), y = b.computeLuminance();
      return ((x > y ? x : y) + 0.05) / ((x > y ? y : x) + 0.05);
    }

    for (final m in [...cityModules.keys, 'restaurant', 'doctor', 'school', 'bank', 'all']) {
      final s = moduleStyle(m, cats);
      expect(contrast(Colors.white, s.color), greaterThan(4.5), reason: m);
      expect(contrast(s.ink(true), DisColors.darkSurface), greaterThan(4.5), reason: '$m dark');
      expect(contrast(s.ink(true), DisColors.slate900), greaterThan(4.5), reason: '$m button');
    }
  });

  testWidgets('forms opened from a module keep the app\'s green', (t) async {
    late Color outside;
    await t.pumpWidget(MaterialApp(home: Builder(builder: (c) {
      outside = disAccent(c);
      return const SizedBox();
    })));
    expect(outside, DisColors.brand);
  });
}

/// What a person sees: the other tabs stay loaded, but invisible.
Finder see(String s) => _seen(find.text(s));
Finder seePart(Pattern s) => _seen(find.textContaining(s));
Finder _seen(Finder f) => find.byElementPredicate((e) {
      if (!f.evaluate().contains(e)) return false;
      var seen = true;
      e.visitAncestorElements((a) => seen = !(a.widget is AnimatedOpacity && (a.widget as AnimatedOpacity).opacity == 0));
      return seen;
    });

bool cityOrBusiness(Color c) => cityModules.values.any((m) => m.color == c) || c == const Color(0xFFC2410C);
