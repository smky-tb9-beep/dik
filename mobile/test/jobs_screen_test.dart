import 'dart:convert';
import 'package:dis_mobile/screens/jobs_screen.dart';
import 'package:dis_mobile/services/api_client.dart';
import 'package:dis_mobile/widgets/entry_form.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  test('ways to apply: an old free text is a call only when it is a number', () {
    expect(jobApply({'contact': '0300-1234567'}), {'phone': '0300-1234567'});
    expect(jobApply({'contact': 'Shop 3, Saddar'}), {'address': 'Shop 3, Saddar'});
    expect(jobApply({'contact': 'x', 'whatsapp': '0300'}), {'whatsapp': '0300'});
  });

  test('days left', () {
    String at(int days) => isoDate(DateTime(DateTime.now().year, DateTime.now().month, DateTime.now().day + days));
    expect(jobLeft({'expires_at': at(0)}, false), ('Last day today', true));
    expect(jobLeft({'expires_at': at(1)}, false), ('1 day left', true));
    expect(jobLeft({'expires_at': at(8)}, false).$2, isFalse);
  });

  testWidgets('the list filters, shows more, and opens a job', (t) async {
    SharedPreferences.setMockInitialValues({});
    t.view.physicalSize = const Size(800, 9000);
    t.view.devicePixelRatio = 1;
    addTearDown(t.view.reset);
    final asked = <Map<String, String>>[];
    Map<String, dynamic> job(int id) => {
          'id': id, 'title': 'Job $id', 'employer': 'Health office', 'area': 'Saddar', 'kind': 'government', 'job_time': 'full', 'open_to': 'women',
          'expires_at': '2099-01-01', 'website': 'https://example.com', 'photos': [], 'description': '',
          'posts': [{'name': 'Nurse $id', 'type': 'medical', 'seats': 2, 'education': 'diploma', 'pay': 'BPS-14'}, {'name': 'Clerk', 'type': 'office', 'seats': 1, 'education': 'inter'}],
        };
    final api = DisApiClient(
      baseUrl: 'http://test/api/v1',
      client: MockClient((r) async {
        final q = r.url.queryParameters;
        asked.add(q);
        final first = q['page'] == '1' ? 1 : 21;
        return http.Response(jsonEncode({'ok': true, 'data': {'items': [for (var i = first; i < (first == 1 ? 21 : 24); i++) job(i)], 'total': 23, 'areas': ['Saddar'], 'counts': {'all': 23, 'government': 23}}}), 200);
      }),
    );
    await t.pumpWidget(MaterialApp(home: Scaffold(body: JobsTab(api: api, isUr: false, onPost: () {}))));
    await t.pumpAndSettle();
    expect(find.text('2 posts'), findsNWidgets(20));
    await t.tap(find.text('Show more'));
    await t.pumpAndSettle();
    expect([find.text('Job 23').evaluate().length, find.text('Show more').evaluate().length], [1, 0]);
    await t.tap(find.text('Government 23'));
    await t.pumpAndSettle();
    expect([asked.last['tab'], asked.last['page']], ['government', '1']);
    await t.enterText(find.byType(TextField), 'nurse');
    await t.pump(const Duration(milliseconds: 500));
    await t.pumpAndSettle();
    expect(asked.last['q'], 'nurse');
    await t.tap(find.text('Job 1'));
    await t.pumpAndSettle();
    for (final s in ['Nurse 1', 'Clerk', 'Diploma · BPS-14', 'Open official website', 'Saddar · Full-time · Only women']) {
      expect(find.text(s), findsOneWidget, reason: s);
    }
  });
}
