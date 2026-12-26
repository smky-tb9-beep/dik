import 'dart:convert';
import 'package:dis_mobile/screens/account_screen.dart';
import 'package:dis_mobile/services/api_client.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Fields of a multipart request.
Map<String, String> _fields(http.Request r) => {
      for (final m in RegExp(r'name="([^"]+)"\r\n(?:content-[^\r]+\r\n)*\r\n([\s\S]*?)\r\n--', caseSensitive: false).allMatches(r.body)) m[1]!: m[2]!,
    };

void main() {
  final sent = <http.Request>[];
  late Map<String, dynamic> profile;

  DisApiClient api({String? token}) => DisApiClient(
        baseUrl: 'http://test/api/v1',
        bearerToken: token,
        client: MockClient((r) async {
          if (r.method != 'GET') sent.add(r);
          if (r.method != 'GET' && r.body.contains('"update"')) profile['user']['phone'] = jsonDecode(r.body)['phone'];
          return http.Response(jsonEncode({'ok': true, 'data': {...profile, 'token': 't'}}), 200);
        }),
      );

  Future<void> open(WidgetTester t, DisApiClient api, {String? form}) async {
    t.view.physicalSize = const Size(1200, 6000);
    t.view.devicePixelRatio = 2;
    addTearDown(t.view.reset);
    await t.pumpWidget(MaterialApp(
      home: AccountScreen(api: api, categories: const [], isUr: false, onAuthChanged: () {}, open: form),
    ));
    await t.pumpAndSettle();
  }

  setUp(() {
    sent.clear();
    SharedPreferences.setMockInitialValues({});
    profile = {
      'user': <String, dynamic>{'id': 1, 'name': 'Test Owner', 'email': 'a@example.com', 'area': 'Saddar', 'phone': '0300-0000001', 'uses': ['hire']},
      'donor': null,
      'listings': [],
      'claims': [],
      'jobs': [
        {
          'id': 7,
          'title': 'Salesman needed',
          'employer': 'Shop',
          'area': 'Saddar',
          'description': 'Selling cloth, ten to eight.',
          'contact': '0300-0000001',
          'status': 'rejected',
          'reject_reason': 'The phone number is wrong.',
          'expires_at': '2020-01-01',
          'created_at': '2020-01-01 10:00:00',
        },
      ],
      'notices': [],
    };
  });

  testWidgets('a rejected job shows its reason and is sent again with a new date', (t) async {
    await open(t, api(token: 't'));
    expect(find.text('Not accepted'), findsOneWidget);
    expect(find.text('Reason: The phone number is wrong.'), findsOneWidget);
    await t.tap(find.text('Fix and resend'));
    await t.pumpAndSettle();
    await t.enterText(find.widgetWithText(TextFormField, 'Post name'), 'N');
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    expect(find.text('Write at least 2 letters'), findsOneWidget);
    expect(sent, isEmpty);
    await t.enterText(find.widgetWithText(TextFormField, 'Post name'), 'Salesman wanted');
    await t.tap(find.text('Type of work'));
    await t.pumpAndSettle();
    await t.tap(find.text('Shop and sales').last);
    await t.pumpAndSettle();
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    final f = _fields(sent.single);
    expect([f['action'], f['id'], f['p1_name'], f['kind'], f['phone']], ['resend', '7', 'Salesman wanted', 'private', '0300-0000001']);
    expect(DateTime.parse(f['expires_at']!).isAfter(DateTime.now()), isTrue);
  });

  testWidgets('posts are added and removed, and arrive numbered without a gap', (t) async {
    await open(t, api(token: 't'), form: 'jobs');
    for (var i = 0; i < 2; i++) {
      await t.tap(find.text('Add another post'));
      await t.pumpAndSettle();
    }
    for (final (i, n) in ['Driver', 'Cook', 'Guard'].indexed) {
      await t.enterText(find.widgetWithText(TextFormField, 'Post name').at(i), n);
    }
    await t.tap(find.text('Remove').at(1));
    await t.pumpAndSettle();
    for (var i = 0; i < 2; i++) {
      await t.tap(find.text('Type of work').at(i));
      await t.pumpAndSettle();
      await t.tap(find.text('Driver').last);
      await t.pumpAndSettle();
    }
    for (final (l, v) in [('Employer, shop or office', 'Shop'), ('Area / Mohalla', 'Saddar'), ('Details', 'Six days a week, ten to eight.')]) {
      await t.enterText(find.widgetWithText(TextFormField, l), v);
    }
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    final f = _fields(sent.single);
    expect([f['action'], f['p1_name'], f['p2_name'], f['p2_type'], f['p2_seats'], f['p3_name']], ['create', 'Driver', 'Guard', 'driver', '1', null]);
  });

  testWidgets('a live job is marked as filled; a filled one is posted again as a new job', (t) async {
    final job = profile['jobs'][0] as Map;
    job['status'] = 'approved';
    job['expires_at'] = '2099-01-01';
    await open(t, api(token: 't'));
    expect(find.text('Extend'), findsNothing); // already past the latest date
    await t.tap(find.text('Mark as filled'));
    await t.pumpAndSettle();
    job['status'] = 'filled';
    await t.tap(find.text('Yes, filled'));
    await t.pumpAndSettle();
    expect(jsonDecode(sent.single.body), {'action': 'fill', 'id': 7});
    expect(find.text('Filled'), findsOneWidget);
    sent.clear();
    await t.tap(find.text('Post again'));
    await t.pumpAndSettle();
    await t.tap(find.text('Type of work'));
    await t.pumpAndSettle();
    await t.tap(find.text('Driver').last);
    await t.pumpAndSettle();
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    final f = _fields(sent.single);
    expect([f['action'], f['copy_of'], f['id']], ['create', '7', null]);
  });

  testWidgets('without a phone number the details form comes first, then the asked form', (t) async {
    profile['user']['phone'] = null;
    await open(t, api(token: 't'), form: 'notices');
    expect(find.text('Your details'), findsOneWidget);
    await t.enterText(find.widgetWithText(TextFormField, 'Phone number'), '0300-0000002');
    await t.tap(find.text('Save'));
    await t.pumpAndSettle();
    expect(find.text('The notice'), findsOneWidget);
  });

  testWidgets('sign-up sends phone and ticks; one tick opens its form', (t) async {
    await open(t, api());
    await t.tap(find.text('Need an account? Register'));
    await t.pumpAndSettle();
    await t.enterText(find.widgetWithText(TextField, 'Phone number'), '0300-0000003');
    await t.tap(find.text('I want to donate blood'));
    await t.tap(find.text('Create Account'));
    await t.pumpAndSettle();
    final body = jsonDecode(sent.first.body);
    expect([body['phone'], body['uses']], ['0300-0000003', ['donor']]);
    expect(find.text('Become a donor'), findsOneWidget);
    expect(find.text('Your blood'), findsOneWidget);
  });
}
