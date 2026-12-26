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
}
