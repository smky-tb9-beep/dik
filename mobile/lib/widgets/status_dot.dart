import 'package:flutter/material.dart';
import '../theme/dis_theme.dart';
import 'entry_form.dart';

/// The clock the server's times are written in, whatever the phone's time zone is (Pakistan has no summer time).
DateTime pakistanNow() => DateTime.now().toUtc().add(const Duration(hours: 5));

/// A coloured dot with the state of something the person sent.
class StatusDot extends StatelessWidget {
  final Color color;
  final String label;
  const StatusDot(this.color, this.label, {super.key});

  /// Ended: to the minute when the server gave an end time, else after its last day.
  static bool expired(Map<String, dynamic> row) {
    final now = pakistanNow();
    final end = DateTime.tryParse('${row['ends_at']}Z');
    return end != null ? !end.isAfter(now) : row['expires_at'] != null && '${row['expires_at']}'.compareTo(isoDate(now)) < 0;
  }

  factory StatusDot.of(Map<String, dynamic> row, bool ur) => switch (row['status']) {
        'approved' when expired(row) => StatusDot(DisColors.slate400, ur ? 'مدت ختم' : 'Expired'),
        'approved' => StatusDot(DisColors.orb2, ur ? 'فعال' : 'Live'),
        'rejected' => StatusDot(DisColors.danger, ur ? 'قبول نہیں ہوا' : 'Not accepted'),
        'filled' => StatusDot(DisColors.slate400, ur ? 'بھرتی مکمل' : 'Filled'),
        'solved' => StatusDot(DisColors.slate400, ur ? 'مسئلہ حل' : 'Solved'),
        'found' => StatusDot(DisColors.slate400, ur ? 'خون مل گیا' : 'Blood found'),
        'removed' => StatusDot(DisColors.slate400, ur ? 'ہٹا دیا گیا' : 'Taken down'),
        _ => StatusDot(DisColors.amber, ur ? 'جائزے کا منتظر' : 'Waiting for review'),
      };

  @override
  Widget build(BuildContext context) => Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(width: 8, height: 8, decoration: BoxDecoration(color: color, shape: BoxShape.circle)),
          const SizedBox(width: 7),
          Text(label, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600)),
        ],
      );
}
