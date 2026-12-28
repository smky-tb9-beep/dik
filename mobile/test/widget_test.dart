import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:dis_mobile/main.dart';
import 'package:dis_mobile/services/api_client.dart';

class _FakeApiClient extends DisApiClient {
  @override
  Future<Map<String, dynamic>> bootstrap({bool includeRemote = true}) async {
    return {
      'app': {'name': 'Apna Dera', 'min_version': '1.0.0'},
      'categories': [
        {
          'slug': 'pharmacy',
          'name_en': 'Pharmacies',
          'name_ur': 'فارمیسی',
          'icon': 'pill',
          'count': 3,
        },
      ],
      'prayer': {
        'today': {
          'hanafi': {
            'Fajr': '05:10',
            'Sunrise': '06:35',
            'Dhuhr': '12:20',
            'Asr': '15:45',
            'Maghrib': '17:20',
            'Isha': '18:45',
          },
        },
      },
    };
  }

  @override
  Future<Map<String, dynamic>> listings({
    String? q,
    String? category,
    double? lat,
    double? lng,
    int page = 1,
    int perPage = 25,
    Set<String> filters = const {},
    String sub = '',
  }) async {
    return {'items': [], 'total': 0, 'page': 1, 'per_page': 25};
  }

  @override
  Future<Map<String, dynamic>> rates() async => {'shop': {'date': null, 'items': []}, 'whole': {'date': null, 'items': []}, 'photo': null};

  @override
  Future<Map<String, dynamic>> donors({String group = '', String area = '', int page = 1}) async =>
      {'items': []};

  @override
  Future<Map<String, dynamic>> jobs([Map<String, String> filter = const {}]) async => {'items': []};

  @override
  Future<Map<String, dynamic>> notices([Map<String, String> filter = const {}]) async => {'items': []};
}

void main() {
  testWidgets('DIS welcome screen transitions to Home and toggles Urdu RTL', (tester) async {
    GoogleFonts.config.allowRuntimeFetching = false;
    SharedPreferences.setMockInitialValues({});
    await tester.pumpWidget(DisApp(apiClient: _FakeApiClient()));
    await tester.pump(const Duration(milliseconds: 250));

    expect(find.text('Starts Here'), findsOneWidget);
    expect(find.text('Get Started'), findsOneWidget);

    await tester.tap(find.text('Get Started'));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));
    await tester.pump(const Duration(milliseconds: 250));

    expect(find.text('Dera Ismail Khan'), findsOneWidget);
    expect(find.text('Pharmacies'), findsOneWidget);

    await tester.tap(find.text('اردو'));
    await tester.pump(const Duration(milliseconds: 250));

    expect(find.text('فارمیسی'), findsOneWidget);
  });
}
