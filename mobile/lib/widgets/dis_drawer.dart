import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../theme/dis_theme.dart';
import 'business_card.dart';

class DisDrawer extends StatelessWidget {
  final bool isUr;
  final bool isDark;
  final bool isLoggedIn;
  final int currentTab;
  final void Function(int tab) onSelectTab;
  final VoidCallback onOpenAccount;
  final VoidCallback onToggleLang;
  final VoidCallback onToggleDark;
  final VoidCallback onOpenCalendar;
  final VoidCallback? onOpenRamadan;

  const DisDrawer({
    super.key,
    required this.isUr,
    required this.isDark,
    required this.isLoggedIn,
    required this.currentTab,
    required this.onSelectTab,
    required this.onOpenAccount,
    required this.onToggleLang,
    required this.onToggleDark,
    required this.onOpenCalendar,
    this.onOpenRamadan,
  });

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final ur = isUr;

    return Drawer(
      backgroundColor: theme.colorScheme.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadiusDirectional.horizontal(
          end: Radius.circular(24),
        ),
      ),
      child: SafeArea(
        child: Column(
          children: [
            // Premium Dark Slate Header Card
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
              child: InkWell(
                borderRadius: BorderRadius.circular(18),
                onTap: () {
                  Navigator.pop(context);
                  onOpenAccount();
                },
                child: Container(
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(18),
                    gradient: const LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [DisColors.slate900, Color(0xFF1E293B)],
                    ),
                  ),
                  child: Row(
                    children: [
                      Container(
                        width: 46,
                        height: 46,
                        decoration: BoxDecoration(
                          color: DisColors.brand,
                          borderRadius: BorderRadius.circular(14),
                        ),
                        alignment: Alignment.center,
                        child: const Text(
                          'DIK',
                          style: TextStyle(
                            color: Colors.white,
                            fontWeight: FontWeight.w900,
                            fontSize: 15,
                          ),
                        ),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              ur ? 'اپنا ڈیرہ' : 'Apna Dera',
                              style: const TextStyle(
                                color: Colors.white,
                                fontWeight: FontWeight.w800,
                                fontSize: 15,
                              ),
                            ),
                            const SizedBox(height: 3),
                            Text(
                              isLoggedIn
                                  ? (ur ? 'اکاؤنٹ منسلک • پروفائل دیکھیں' : 'Signed in • View My Account')
                                  : (ur ? 'لاگ ان یا نیا اکاؤنٹ بنائیں' : 'Sign in or create account'),
                              style: const TextStyle(
                                color: DisColors.orb3,
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                      const Icon(
                        Icons.chevron_right_rounded,
                        color: Colors.white60,
                      ),
                    ],
                  ),
                ),
              ),
            ),

            Expanded(
              child: ListView(
                padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                children: [
                  _navTile(
                    context,
                    icon: Icons.home_rounded,
                    label: ur ? 'ہوم' : 'Home',
                    selected: currentTab == 0,
                    onTap: () => _go(context, 0),
                  ),
                  _navTile(
                    context,
                    icon: Icons.storefront_rounded,
                    label: ur ? 'ڈائریکٹری' : 'Business Directory',
                    selected: currentTab == 1,
                    onTap: () => _go(context, 1),
                  ),
                  _navTile(
                    context,
                    icon: Icons.auto_awesome_rounded,
                    label: ur ? 'لہر سے پوچھیں' : 'Ask Lehar',
                    selected: currentTab == 2,
                    accent: DisColors.brand,
                    onTap: () => _go(context, 2),
                  ),
                  _navTile(
                    context,
                    icon: Icons.groups_rounded,
                    label: ur ? 'منڈی، خون، ملازمتیں' : 'Mandi, Donors & Jobs',
                    selected: currentTab == 3,
                    onTap: () => _go(context, 3),
                  ),
                  _navTile(
                    context,
                    icon: Icons.nights_stay_rounded,
                    label: ur ? 'اوقاتِ نماز' : 'Prayer & Alerts',
                    selected: currentTab == 4,
                    onTap: () => _go(context, 4),
                  ),
                  _navTile(
                    context,
                    icon: Icons.calendar_month_rounded,
                    label: ur ? 'کیلنڈر' : 'Calendar',
                    onTap: () {
                      Navigator.pop(context);
                      onOpenCalendar();
                    },
                  ),
                  if (onOpenRamadan != null)
                    _navTile(
                      context,
                      icon: Icons.nights_stay_outlined,
                      label: ur ? 'رمضان کے اوقات' : 'Ramadan times',
                      onTap: () {
                        Navigator.pop(context);
                        onOpenRamadan!();
                      },
                    ),

                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 8, horizontal: 8),
                    child: Divider(height: 1),
                  ),

                  _navTile(
                    context,
                    icon: Icons.add_business_rounded,
                    label: ur ? 'کاروبار / پوسٹ شامل کریں' : 'Submit Business / Post',
                    accent: DisColors.blue,
                    onTap: () {
                      Navigator.pop(context);
                      onOpenAccount();
                    },
                  ),
                  _navTile(
                    context,
                    icon: Icons.emergency_rounded,
                    label: ur ? 'ہنگامی ہیلپ لائنز (1122 / 15)' : 'Emergency Helplines',
                    accent: DisColors.danger,
                    onTap: () {
                      Navigator.pop(context);
                      _showEmergencySheet(context, ur);
                    },
                  ),

                  const Padding(
                    padding: EdgeInsets.symmetric(vertical: 8, horizontal: 8),
                    child: Divider(height: 1),
                  ),

                  ListTile(
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                    ),
                    leading: const Icon(Icons.translate_rounded, size: 21),
                    title: Text(
                      ur ? 'زبان تبدیل کریں (English)' : 'Switch to Urdu (اردو)',
                      style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
                    ),
                    onTap: () {
                      HapticFeedback.selectionClick();
                      onToggleLang();
                    },
                  ),
                  SwitchListTile(
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(12),
                    ),
                    secondary: Icon(
                      isDark ? Icons.light_mode_rounded : Icons.dark_mode_outlined,
                      size: 21,
                    ),
                    title: Text(
                      ur ? 'ڈارک موڈ' : 'Dark Mode',
                      style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
                    ),
                    value: isDark,
                    onChanged: (_) {
                      HapticFeedback.selectionClick();
                      onToggleDark();
                    },
                  ),
                ],
              ),
            ),

            Padding(
              padding: const EdgeInsets.fromLTRB(20, 8, 20, 14),
              child: Row(
                children: [
                  Text(
                    'Apna Dera v1.2.1',
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: theme.colorScheme.onSurfaceVariant,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  const Spacer(),
                  TextButton(
                    onPressed: () => DisLauncher.privacyPolicy(isUr),
                    child: Text(isUr ? 'رازداری کی پالیسی' : 'Privacy policy'),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  void _go(BuildContext context, int tab) {
    HapticFeedback.selectionClick();
    Navigator.pop(context);
    onSelectTab(tab);
  }

  Widget _navTile(
    BuildContext context, {
    required IconData icon,
    required String label,
    bool selected = false,
    Color? accent,
    required VoidCallback onTap,
  }) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    return ListTile(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      selected: selected,
      selectedTileColor: isDark
          ? DisColors.slate800
          : const Color(0xFFF1F5F9),
      leading: Icon(
        icon,
        size: 21,
        color: accent ??
            (selected
                ? (isDark ? Colors.white : DisColors.slate900)
                : theme.colorScheme.onSurfaceVariant),
      ),
      title: Text(
        label,
        style: TextStyle(
          fontWeight: selected ? FontWeight.w800 : FontWeight.w600,
          fontSize: 14,
          color: selected
              ? (isDark ? Colors.white : DisColors.slate900)
              : null,
        ),
      ),
      onTap: onTap,
    );
  }

  void _showEmergencySheet(BuildContext context, bool ur) {
    final numbers = [
      ('Rescue 1122', ur ? 'ایمبولینس / فائر / ریسکیو' : 'Ambulance, Fire & Rescue', '1122'),
      ('Police 15', ur ? 'پولیس ایمرجنسی' : 'Police Emergency', '15'),
      ('Edhi 115', ur ? 'ایدھی ایمبولینس' : 'Edhi Ambulance', '115'),
      ('Fire Brigade', ur ? 'فائر بریگیڈ' : 'Fire Emergency', '16'),
      ('Motorway Police', ur ? 'موٹروے اور ہائی وے' : 'Highway / Motorway Help', '130'),
    ];

    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
      ),
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(20, 4, 20, 20),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Icon(Icons.emergency_rounded, color: DisColors.danger),
                  const SizedBox(width: 8),
                  Text(
                    ur ? 'ہنگامی ہیلپ لائنز' : 'Emergency Helplines',
                    style: Theme.of(ctx).textTheme.titleLarge?.copyWith(
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              ...numbers.map(
                (n) => ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: Text(n.$1, style: const TextStyle(fontWeight: FontWeight.w700)),
                  subtitle: Text(n.$2),
                  trailing: FilledButton.tonalIcon(
                    style: FilledButton.styleFrom(
                      backgroundColor: DisColors.dangerSoft,
                      foregroundColor: DisColors.danger,
                      visualDensity: VisualDensity.compact,
                    ),
                    onPressed: () => DisLauncher.call(n.$3),
                    icon: const Icon(Icons.call_rounded, size: 16),
                    label: Text(n.$3, style: const TextStyle(fontWeight: FontWeight.w800)),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
