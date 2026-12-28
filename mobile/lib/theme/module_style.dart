import 'package:flutter/material.dart';
import 'dis_theme.dart';

/// The colour, icon and name of one module: 'jobs', 'notices', 'blood', 'mandi', 'calendar', a business type, or 'all' places.
class ModuleStyle {
  final Color color;
  final IconData icon;
  final String en, ur;
  const ModuleStyle(this.color, this.icon, this.en, this.ur);

  /// For text and icons on a card.
  Color ink(bool dark) => dark ? HSLColor.fromColor(color).withLightness(0.76).withSaturation(0.75).toColor() : color;
  Color soft(bool dark) => color.withValues(alpha: dark ? 0.38 : 0.1);
  String title(bool isUr) => isUr ? ur : en;
}

const cityModules = {
  'jobs': ModuleStyle(Color(0xFF4338CA), Icons.work_outline_rounded, 'Jobs', 'ملازمتیں'),
  'notices': ModuleStyle(Color(0xFF92400E), Icons.campaign_outlined, 'Notices', 'اعلانات'),
  'blood': ModuleStyle(Color(0xFFB91C1C), Icons.bloodtype_outlined, 'Blood', 'خون'),
  'mandi': ModuleStyle(Color(0xFF3F6212), Icons.storefront_outlined, 'Mandi rates', 'منڈی ریٹ'),
  'calendar': ModuleStyle(Color(0xFF0F766E), Icons.calendar_month_outlined, 'Calendar', 'کیلنڈر'),
};

Color _typeColor(String slug) => switch (slug) {
      'restaurant' => const Color(0xFFC2410C),
      'doctor' || 'hospital' || 'pharmacy' => const Color(0xFF0369A1),
      'school' || 'college' => const Color(0xFF6D28D9),
      _ => DisColors.brand,
    };

ModuleStyle moduleStyle(String module, [List<Map<String, dynamic>> categories = const []]) {
  if (cityModules[module] case final m?) return m;
  if (module == 'all') return const ModuleStyle(DisColors.brand, Icons.search_rounded, 'All places', 'تمام مقامات');
  final c = categories.where((c) => c['slug'] == module).firstOrNull;
  final en = '${c?['name_en'] ?? module}', ur = '${c?['name_ur'] ?? ''}';
  return ModuleStyle(_typeColor(module), disCategoryIcon('${c?['icon'] ?? module}'), en, ur.isEmpty ? en : ur);
}

/// Tells a list that it is open as a full module screen, and what to show first. Without it the list looks as it does inside other pages.
class ModuleScope extends InheritedWidget {
  final ModuleStyle style;
  final String sub, q;
  final Map<String, String> filters;
  final VoidCallback onBack, onAskLehar;

  const ModuleScope({
    super.key,
    required this.style,
    this.sub = '',
    this.q = '',
    this.filters = const {},
    required this.onBack,
    required this.onAskLehar,
    required super.child,
  });

  static ModuleScope? of(BuildContext c) => c.dependOnInheritedWidgetOfExactType<ModuleScope>();

  /// For initState, where a widget cannot listen yet.
  static ModuleScope? read(BuildContext c) => c.getInheritedWidgetOfExactType<ModuleScope>();

  @override
  bool updateShouldNotify(ModuleScope old) => style.color != old.style.color || style.en != old.style.en;
}
