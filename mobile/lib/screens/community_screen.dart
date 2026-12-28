import 'package:flutter/material.dart';
import '../services/api_client.dart';
import '../theme/module_style.dart';
import '../widgets/entry_form.dart';
import '../widgets/module_frame.dart';
import 'calendar_screen.dart';
import 'ramadan_screen.dart';
import 'rates_screen.dart';

/// City: a tile for each module, with one live line.
class CityScreen extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;

  /// On the screen now; the live lines load again each time it opens.
  final bool active;
  final String? hijri;
  final bool ramadanOpen;
  final void Function(String module, {String sub}) onOpen;

  const CityScreen({super.key, required this.api, required this.isUr, required this.active, this.hijri, this.ramadanOpen = false, required this.onOpen});

  @override
  State<CityScreen> createState() => _CityScreenState();
}

class _CityScreenState extends State<CityScreen> {
  final Map<String, Map<String, dynamic>> _got = {};

  @override
  void initState() {
    super.initState();
    if (widget.active) _load();
  }

  @override
  void didUpdateWidget(covariant CityScreen old) {
    super.didUpdateWidget(old);
    if (widget.active && !old.active) _load();
  }

  Future<void> _load() async {
    Future<void> one(String module, Future<Map<String, dynamic>> Function() ask) async {
      Map<String, dynamic>? r;
      try {
        r = await ask();
      } catch (_) {} // no line is better than an old or wrong one
      if (mounted) setState(() => r == null ? _got.remove(module) : _got[module] = r);
    }

    await Future.wait([
      one('jobs', () => widget.api.jobs({'limit': '1'})),
      one('notices', () => widget.api.notices({'limit': '1'})),
      one('blood', widget.api.blood),
      one('mandi', widget.api.rates),
    ]);
  }

  String? _line(String module) {
    final ur = widget.isUr;
    final d = _got[module];
    switch (module) {
      case 'jobs':
        final n = d?['total'];
        return n is! int || n == 0 ? null : (ur ? (n == 1 ? '1 ملازمت' : '$n ملازمتیں') : (n == 1 ? '1 open job' : '$n open jobs'));
      case 'notices':
        final n = d?['total'], important = (d?['counts'] as Map?)?['important'];
        if (n is! int || n == 0) return null;
        final all = ur ? (n == 1 ? '1 اعلان' : '$n اعلانات') : (n == 1 ? '1 notice' : '$n notices');
        return important is! int || important == 0 ? all : '$all${ur ? '، $important اہم' : ', $important important'}';
      case 'blood':
        final n = (d?['items'] as List?)?.length ?? 0;
        return n == 0 ? null : (ur ? (n == 1 ? 'ایک شخص کو خون چاہیے' : '$n افراد کو خون چاہیے') : (n == 1 ? '1 person needs blood' : '$n people need blood'));
      case 'mandi':
        final date = d == null ? null : rateList(d, 'shop').date ?? rateList(d, 'whole').date;
        return date == null ? null : (rateAge(date) <= 0 ? (ur ? 'آج کے نرخ' : 'Updated today') : dayName(date, ur));
      case 'calendar':
        return widget.hijri;
    }
    return null;
  }

  @override
  Widget build(BuildContext context) => RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: EdgeInsets.fromLTRB(16, 8, 16, MediaQuery.paddingOf(context).bottom + 12),
          children: [
            ModuleTiles(
              isUr: widget.isUr,
              onOpen: (id) => id == 'ramadan' ? widget.onOpen('calendar', sub: 'ramadan') : widget.onOpen(id),
              tiles: [
                for (final e in cityModules.entries) (id: e.key, style: e.value, line: _line(e.key)),
                if (widget.ramadanOpen)
                  (id: 'ramadan', style: const ModuleStyle(Color(0xFF0F766E), Icons.nights_stay_outlined, 'Ramadan times', 'رمضان کے اوقات'), line: null),
              ],
            ),
          ],
        ),
      );
}

/// The Calendar module: the month, and the Ramadan times while they are open.
class CalendarModule extends StatefulWidget {
  final DisApiClient api;
  final bool isUr;
  final bool ramadanOpen;
  const CalendarModule({super.key, required this.api, required this.isUr, required this.ramadanOpen});

  @override
  State<CalendarModule> createState() => _CalendarModuleState();
}

class _CalendarModuleState extends State<CalendarModule> {
  late String _sub = ModuleScope.read(context)!.sub;

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    return ModuleFrame(
      isUr: ur,
      submenu: [if (widget.ramadanOpen || _sub == 'ramadan') ...[('', ur ? 'مہینہ' : 'Month', null), ('ramadan', ur ? 'رمضان' : 'Ramadan', null)]],
      selected: _sub,
      onSelect: (v) => setState(() => _sub = v),
      child: _sub == 'ramadan' ? RamadanScreen(key: ValueKey('r$ur'), api: widget.api, isUr: ur) : CalendarScreen(key: ValueKey('c$ur'), api: widget.api, isUr: ur, ramadanOpen: widget.ramadanOpen),
    );
  }
}
