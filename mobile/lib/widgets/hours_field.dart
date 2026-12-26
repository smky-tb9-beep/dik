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

  static String _time(int m) {
    final h = m ~/ 60;
    final min = m % 60 == 0 ? '' : ':${(m % 60).toString().padLeft(2, '0')}';
    return '${h % 12 == 0 ? 12 : h % 12}$min${h < 12 ? 'am' : 'pm'}';
  }

  void _change(VoidCallback fn) {
    setState(fn);
    widget.controller.text = _rows.map((r) {
      final days = r[0] == r[1] ? _days[r[0]] : '${_days[r[0]]}-${_days[r[1]]}';
      return r[2] == _allDay ? '$days 24 hours' : '$days ${_time(r[2])}-${_time(r[3])}';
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
    final times = {for (var m = 0; m < 1440; m += 30) m: _time(m)};
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      mainAxisSize: MainAxisSize.min,
      children: [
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
