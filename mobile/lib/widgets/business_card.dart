import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../config.dart';
import '../screens/business_screen.dart';
import '../services/api_client.dart';
import '../theme/dis_theme.dart';

/// Launches phone dialer, WhatsApp, or Google Maps directions cleanly.
class DisLauncher {
  static Future<void> call(String phone) async {
    final clean = phone.replaceAll(RegExp(r'[^0-9+]'), '');
    if (clean.isEmpty) return;
    await launchUrl(Uri(scheme: 'tel', path: clean));
  }

  static Future<void> privacyPolicy(bool ur) async {
    await launchUrl(
      AppConfig.sitePage('privacy.php', ur: ur),
      mode: LaunchMode.externalApplication,
    );
  }

  static Future<void> whatsapp(String phone) async {
    var digits = phone.replaceAll(RegExp(r'[^0-9]'), '');
    if (digits.startsWith('0') && digits.length == 11) {
      digits = '92${digits.substring(1)}';
    }
    if (digits.isEmpty) return;
    final uri = Uri.parse('https://wa.me/$digits');
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  static Future<void> directions(double lat, double lng, String label) async {
    final uri = Uri.parse(
      'https://www.google.com/maps/search/?api=1&query=$lat,$lng',
    );
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }
}

/// Whether a place is open now, as the server said a moment ago; nothing when it is not known.
class OpenTag extends StatelessWidget {
  final Object? open;
  final bool isUr;
  const OpenTag(this.open, {super.key, required this.isUr});

  @override
  Widget build(BuildContext context) => open is! bool
      ? const SizedBox.shrink()
      : Text(
          open == true ? (isUr ? 'ابھی کھلا ہے' : 'Open now') : (isUr ? 'ابھی بند ہے' : 'Closed now'),
          style: TextStyle(
            fontSize: 12,
            fontWeight: FontWeight.w700,
            color: open == true
                ? (Theme.of(context).brightness == Brightness.dark ? DisColors.orb2 : DisColors.brand)
                : Theme.of(context).colorScheme.onSurfaceVariant,
          ),
        );
}

/// Marks every paid place, job or notice.
class SponsoredTag extends StatelessWidget {
  final bool isUr;
  const SponsoredTag({super.key, required this.isUr});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(6),
        border: Border.all(color: theme.colorScheme.outlineVariant),
      ),
      child: Text(
        isUr ? 'اشتہار' : 'Sponsored',
        style: theme.textTheme.bodySmall?.copyWith(
          fontSize: 11,
          fontWeight: FontWeight.w700,
          color: theme.colorScheme.onSurfaceVariant,
        ),
      ),
    );
  }
}

class BusinessCard extends StatelessWidget {
  final Map<String, dynamic> item;
  final bool isUr;
  final DisApiClient api;
  final VoidCallback? onTap;

  const BusinessCard({
    super.key,
    required this.item,
    required this.isUr,
    required this.api,
    this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isDark = theme.brightness == Brightness.dark;
    final id = (item['id'] as num?)?.toInt() ?? 0;
    final name = item['name']?.toString() ?? '';
    final cat = item['category']?.toString() ?? '';
    final catLabel = item['category_label']?.toString() ?? cat;
    final style = disCategoryStyle(cat);
    final area = item['area']?.toString();
    final phone = item['phone']?.toString();
    final hours = item['hours']?.toString();
    final verified = item['verified'] == true;
    final dist = item['distance_km'] as num?;
    final lat = item['lat'] as num?;
    final lng = item['lng'] as num?;
    final hasPhone = phone != null && phone.isNotEmpty;
    final hasCoords = lat != null && lng != null;
    final tags = item['tags'] as List? ?? const [];

    return Material(
      color: isDark ? DisColors.darkSurface : DisColors.surface,
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
        borderRadius: BorderRadius.circular(18),
        onTap: onTap ?? () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => BusinessScreen(item: item, api: api, isUr: isUr))),
        child: Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            border: Border.all(
              color: isDark ? DisColors.darkLine : const Color(0xFFEAECEF),
            ),
            boxShadow: isDark
                ? null
                : [
                    BoxShadow(
                      color: DisColors.slate900.withValues(alpha: 0.03),
                      blurRadius: 10,
                      offset: const Offset(0, 3),
                    ),
                  ],
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    width: 44,
                    height: 44,
                    decoration: BoxDecoration(
                      color: isDark
                          ? style.fg.withValues(alpha: 0.16)
                          : style.bg,
                      borderRadius: BorderRadius.circular(13),
                    ),
                    child: Icon(style.icon, color: style.fg, size: 21),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                name,
                                style: theme.textTheme.titleMedium?.copyWith(
                                  fontWeight: FontWeight.w800,
                                  fontSize: 15.5,
                                  letterSpacing: -0.2,
                                ),
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                              ),
                            ),
                            if (verified) ...[
                              const SizedBox(width: 4),
                              const Icon(
                                Icons.verified_rounded,
                                size: 16,
                                color: DisColors.blue,
                              ),
                            ],
                          ],
                        ),
                        const SizedBox(height: 3),
                        Wrap(
                          spacing: 6,
                          runSpacing: 4,
                          crossAxisAlignment: WrapCrossAlignment.center,
                          children: [
                            if (item['sponsored'] == true) SponsoredTag(isUr: isUr),
                            if (item['open'] is bool) OpenTag(item['open'], isUr: isUr),
                            Text(
                              catLabel,
                              style: theme.textTheme.bodySmall?.copyWith(
                                color: style.fg,
                                fontWeight: FontWeight.w700,
                                fontSize: 12,
                              ),
                            ),
                            if (area != null && area.isNotEmpty)
                              Text(
                                '• $area',
                                style: theme.textTheme.bodySmall?.copyWith(
                                  color: theme.colorScheme.onSurfaceVariant,
                                  fontSize: 12,
                                ),
                              ),
                            if (dist != null)
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 7,
                                  vertical: 2,
                                ),
                                decoration: BoxDecoration(
                                  color: isDark
                                      ? DisColors.slate800
                                      : const Color(0xFFF1F5F9),
                                  borderRadius: BorderRadius.circular(6),
                                ),
                                child: Text(
                                  '${dist.toStringAsFixed(1)} km',
                                  style: TextStyle(
                                    fontSize: 11,
                                    fontWeight: FontWeight.w700,
                                    color: isDark
                                        ? Colors.white70
                                        : DisColors.slate700,
                                  ),
                                ),
                              ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              if (hours != null && hours.isNotEmpty) ...[
                const SizedBox(height: 8),
                Row(
                  children: [
                    Icon(
                      Icons.schedule_rounded,
                      size: 13.5,
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                    const SizedBox(width: 5),
                    Expanded(
                      child: Text(
                        hours,
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: theme.colorScheme.onSurfaceVariant,
                          fontSize: 12,
                        ),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  ],
                ),
              ],
              if (tags.isNotEmpty) ...[
                const SizedBox(height: 8),
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    for (final tag in tags)
                      Container(
                        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(7),
                          border: Border.all(color: theme.colorScheme.outlineVariant),
                        ),
                        child: Text('$tag', style: theme.textTheme.bodySmall?.copyWith(fontSize: 12)),
                      ),
                  ],
                ),
                if (item['checked'] != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 5),
                    child: Text(
                      '${item['checked']}',
                      style: theme.textTheme.bodySmall?.copyWith(fontSize: 11.5, color: theme.colorScheme.onSurfaceVariant),
                    ),
                  ),
              ],
              if (hasPhone || hasCoords) ...[
                const SizedBox(height: 12),
                Row(
                  children: [
                    if (hasPhone) ...[
                      Expanded(
                        child: _actionButton(
                          context,
                          icon: Icons.call_rounded,
                          label: isUr ? 'کال کریں' : 'Call',
                          primary: true,
                          onTap: () {
                            if (id > 0) api.recordListingClick(id);
                            DisLauncher.call(phone);
                          },
                        ),
                      ),
                      const SizedBox(width: 8),
                      _iconAction(
                        context,
                        icon: Icons.chat_rounded,
                        color: DisColors.whatsapp,
                        tooltip: 'WhatsApp',
                        onTap: () {
                          if (id > 0) api.recordListingClick(id);
                          DisLauncher.whatsapp(phone);
                        },
                      ),
                    ],
                    if (hasPhone && hasCoords) const SizedBox(width: 8),
                    if (hasCoords && !hasPhone)
                      Expanded(
                        child: _actionButton(
                          context,
                          icon: Icons.directions_rounded,
                          label: isUr ? 'نقشے پر راستہ دیکھیں' : 'Get Directions',
                          primary: false,
                          accent: DisColors.blue,
                          onTap: () {
                            if (id > 0) api.recordListingClick(id);
                            DisLauncher.directions(
                              lat.toDouble(),
                              lng.toDouble(),
                              name,
                            );
                          },
                        ),
                      ),
                    if (hasCoords && hasPhone)
                      _iconAction(
                        context,
                        icon: Icons.directions_rounded,
                        color: DisColors.blue,
                        tooltip: isUr ? 'راستہ' : 'Directions',
                        onTap: () {
                          if (id > 0) api.recordListingClick(id);
                          DisLauncher.directions(
                            lat.toDouble(),
                            lng.toDouble(),
                            name,
                          );
                        },
                      ),
                  ],
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Widget _actionButton(
    BuildContext context, {
    required IconData icon,
    required String label,
    required bool primary,
    Color? accent,
    required VoidCallback onTap,
  }) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final bg = isDark
        ? (primary ? Colors.white.withValues(alpha: 0.08) : DisColors.blue.withValues(alpha: 0.14))
        : Colors.white;
    final fg = primary
        ? (isDark ? Colors.white : DisColors.slate900)
        : (accent ?? DisColors.blue);
    final border = isDark
        ? Colors.white.withValues(alpha: 0.14)
        : const Color(0xFFE2E8F0);

    return Material(
      color: bg,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onTap,
        child: Container(
          height: 40,
          padding: const EdgeInsets.symmetric(horizontal: 12),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: border),
          ),
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(icon, size: 16, color: fg),
              const SizedBox(width: 7),
              Text(
                label,
                style: TextStyle(
                  color: fg,
                  fontWeight: FontWeight.w700,
                  fontSize: 13.5,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _iconAction(
    BuildContext context, {
    required IconData icon,
    required Color color,
    required String tooltip,
    required VoidCallback onTap,
  }) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return Tooltip(
      message: tooltip,
      child: Material(
        color: isDark ? Colors.white.withValues(alpha: 0.08) : Colors.white,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: onTap,
          child: Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(12),
              border: Border.all(
                color: isDark
                    ? Colors.white.withValues(alpha: 0.14)
                    : const Color(0xFFE2E8F0),
              ),
            ),
            child: Icon(icon, size: 18, color: color),
          ),
        ),
      ),
    );
  }
}
