import 'dart:convert';
import 'package:dis_mobile/screens/account_screen.dart';
import 'package:dis_mobile/services/api_client.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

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
    await t.enterText(find.widgetWithText(TextFormField, 'Job title'), 'No');
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    expect(find.text('Write at least 5 letters'), findsOneWidget);
    expect(sent, isEmpty);
    await t.enterText(find.widgetWithText(TextFormField, 'Job title'), 'Salesman wanted');
    await t.tap(find.text('Send for review'));
    await t.pumpAndSettle();
    expect(sent.single.method, 'PUT');
    final body = jsonDecode(sent.single.body);
    expect([body['id'], body['title']], [7, 'Salesman wanted']);
    expect(DateTime.parse(body['expires_at']).isAfter(DateTime.now()), isTrue);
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
