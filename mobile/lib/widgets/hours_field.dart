import 'package:flutter/material.dart';

/// Opening hours as dropdown rows. Writes the website's pattern to [controller]: "Mon-Thu 9am-5pm, Fri 9am-1pm".
class HoursField extends StatefulWidget {
  const HoursField({super.key, required this.controller, required this.isUr});

  final TextEditingController controller;
  final bool isUr;

  @override
  State<HoursField> createState() => _HoursFieldState();
}

class _HoursFieldState extends State<HoursField> {
  static const _days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  static const _daysUr = ['پیر', 'منگل', 'بدھ', 'جمعرات', 'جمعہ', 'ہفتہ', 'اتوار'];
  static const _allDay = -1;

  /// [first day, last day, opens, closes]; times in minutes, opens may be [_allDay].
  final List<List<int>> _rows = [];

  /// Saved text the rows cannot show; kept until the person chooses new hours.
  String? _unread;

  @override
  void initState() {
    super.initState();
    final text = widget.controller.text.trim();
    if (text.isEmpty) return;
    for (final part in text.split(RegExp(r'[;,]\s*'))) {
      final row = _parse(part);
      if (row == null) {
        _rows.clear();
        _unread = text;
        return;
      }
      _rows.add(row);
    }
  }

  static List<int>? _parse(String part) {
    if (part == '24/7') return [0, 6, _allDay, 1020];
    final m = RegExp(r'^(\w{3})(?:-(\w{3}))? (?:(24 hours)|(\d+)(?::(\d\d))?(am|pm)-(\d+)(?::(\d\d))?(am|pm))$').firstMatch(part);
    if (m == null) return null;
    final from = _days.indexOf(m[1]!), to = m[2] == null ? from : _days.indexOf(m[2]!);
    if (from < 0 || to < 0) return null;
    if (m[3] != null) return [from, to, _allDay, 1020];
    int min(String h, String? i, String ap) => int.parse(h) % 12 * 60 + int.parse(i ?? '0') + (ap == 'pm' ? 720 : 0);
    return [from, to, min(m[4]!, m[5], m[6]!), min(m[7]!, m[8], m[9]!)];
  }

  void _change(VoidCallback fn) {
    setState(() {
      fn();
      _unread = null;
    });
    widget.controller.text = _rows.map((r) {
      final days = r[0] == r[1] ? _days[r[0]] : '${_days[r[0]]}-${_days[r[1]]}';
      return r[2] == _allDay ? '$days 24 hours' : '$days ${hoursTime(r[2])}-${hoursTime(r[3])}';
    }).join(', ');
  }

  Widget _pick(List<int> row, int i, String label, Map<int, String> items) => Expanded(
        child: DropdownButtonFormField<int>(
          key: ValueKey('$i-${identityHashCode(row)}'),
          initialValue: row[i],
          isExpanded: true,
          decoration: InputDecoration(labelText: label),
          items: [for (final e in items.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
          onChanged: (v) => _change(() => row[i] = v ?? row[i]),
        ),
      );

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final days = {for (var d = 0; d < 7; d++) d: (ur ? _daysUr : _days)[d]};
    final times = {
      for (final m in {for (var m = 0; m < 1440; m += 30) m, for (final r in _rows) ...[if (r[2] >= 0) r[2], r[3]]}.toList()..sort()) m: hoursTime(m),
    };
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
        if (_unread != null) Padding(padding: const EdgeInsets.only(bottom: 8), child: Text(_unread!)),
        for (final row in _rows) ...[
          Row(children: [
            _pick(row, 0, ur ? 'پہلا دن' : 'First day', days),
            const SizedBox(width: 8),
            _pick(row, 1, ur ? 'آخری دن' : 'Last day', days),
            IconButton(
              tooltip: ur ? 'یہ اوقات ہٹائیں' : 'Remove these hours',
              onPressed: () => _change(() => _rows.remove(row)),
              icon: const Icon(Icons.close),
            ),
          ]),
          const SizedBox(height: 8),
          Row(children: [
            _pick(row, 2, ur ? 'کھلتا ہے' : 'Opens', {_allDay: ur ? '24 گھنٹے' : '24 hours', ...times}),
            const SizedBox(width: 8),
            if (row[2] == _allDay) const Spacer() else _pick(row, 3, ur ? 'بند ہوتا ہے' : 'Closes', times),
            const SizedBox(width: 48),
          ]),
          const SizedBox(height: 14),
        ],
        if (_rows.length < 7)
          OutlinedButton.icon(
            onPressed: () => _change(() => _rows.add(_rows.isEmpty ? [0, 5, 540, 1020] : [4, 4, 540, 780])),
            icon: const Icon(Icons.schedule_outlined, size: 18),
            label: Text(_rows.isEmpty
                ? (ur ? 'اوقات شامل کریں (اختیاری)' : 'Add opening hours (optional)')
                : (ur ? 'دوسرے دن یا وقفہ شامل کریں' : 'Add other days or a break')),
          ),
      ],
    );
  }
}

/// Minutes after midnight as "9am" or "5:30pm", like hours_time() on the server.
String hoursTime(int m) {
  final h = m ~/ 60;
  final min = m % 60 == 0 ? '' : ':${(m % 60).toString().padLeft(2, '0')}';
  return '${h % 12 == 0 ? 12 : h % 12}$min${h < 12 ? 'am' : 'pm'}';
}
