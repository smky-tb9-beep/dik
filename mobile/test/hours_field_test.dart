import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:dis_mobile/widgets/hours_field.dart';

void main() {
  testWidgets('rows write the website pattern', (tester) async {
    final c = TextEditingController();
    await tester.pumpWidget(MaterialApp(home: Scaffold(body: SingleChildScrollView(child: HoursField(controller: c, isUr: false)))));
    await tester.tap(find.text('Add opening hours (optional)'));
    await tester.pump();
    expect(c.text, 'Mon-Sat 9am-5pm');
    await tester.tap(find.text('Sat'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Thu').last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Add other days or a break'));
    await tester.pump();
    expect(c.text, 'Mon-Thu 9am-5pm, Fri 9am-1pm');
    await tester.tap(find.byIcon(Icons.close).first);
    await tester.pump();
    expect(c.text, 'Fri 9am-1pm');
  });

  testWidgets('saved hours open as rows; unreadable text is kept until changed', (tester) async {
    Future<TextEditingController> show(String text) async {
      final c = TextEditingController(text: text);
      await tester.pumpWidget(MaterialApp(home: Scaffold(body: SingleChildScrollView(child: HoursField(key: UniqueKey(), controller: c, isUr: false)))));
      return c;
    }

    final c = await show('Mon-Thu 9:15am-5pm, Fri 24 hours');
    expect(find.text('9:15am'), findsOneWidget);
    await tester.tap(find.byIcon(Icons.close).last);
    await tester.pump();
    expect(c.text, 'Mon-Thu 9:15am-5pm');

    final old = await show('Mo-Fr');
    expect(find.text('Mo-Fr'), findsOneWidget);
    expect(old.text, 'Mo-Fr');
  });
}
