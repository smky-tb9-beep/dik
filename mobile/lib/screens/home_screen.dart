import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../services/api_client.dart';
import '../services/offline_cache.dart';
import '../theme/dis_theme.dart';
import '../widgets/lehar_orb.dart';
import '../widgets/business_card.dart';
import '../widgets/shimmer_box.dart';
import 'rates_screen.dart';
import '../widgets/entry_form.dart';

class HomeScreen extends StatefulWidget {
  final DisApiClient api;
  final Map<String, dynamic>? bootstrap;
  final bool loading;
  final bool offline;
  final String? error;
  final bool isUr;
  final bool isLoggedIn;
  final Future<void> Function() onRefresh;
  final VoidCallback onOpenDrawer;
  final VoidCallback onOpenAccount;
  final VoidCallback onToggleLang;
  final void Function(String? category, String? query) onOpenDirectory;
  final VoidCallback onOpenAsk;
  final void Function(int subTab) onOpenCommunity;
  final VoidCallback onOpenPrayer;
  final VoidCallback? onOpenRamadan;

  const HomeScreen({
    super.key,
    required this.api,
    required this.bootstrap,
    required this.loading,
    required this.offline,
    required this.error,
    required this.isUr,
    required this.isLoggedIn,
    required this.onRefresh,
    required this.onOpenDrawer,
    required this.onOpenAccount,
    required this.onToggleLang,
    required this.onOpenDirectory,
    required this.onOpenAsk,
    required this.onOpenCommunity,
    required this.onOpenPrayer,
    this.onOpenRamadan,
  });

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  List<Map<String, dynamic>> _featured = [];
  Map<String, dynamic>? _rates;

  @override
  void initState() {
    super.initState();
    _loadLiveHighlights();
  }

  Future<void> _loadLiveHighlights() async {
    try {
      final results = await Future.wait([
        widget.api.listings(perPage: 8),
        widget.api.rates(),
      ]);
      await OfflineCache.save('home_featured', results[0]);
      await OfflineCache.save('rates', results[1]);
      if (!mounted) return;
      setState(() {
        _featured = (results[0]['items'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _rates = results[1];
      });
    } catch (_) {
      final f = await OfflineCache.load('home_featured');
      final m = await OfflineCache.load('rates');
      if (!mounted) return;
      setState(() {
        _featured = (f?.data['items'] as List? ?? [])
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
        _rates = m?.data;
      });
    }
  }

  Future<void> _refreshAll() async {
    await Future.wait([widget.onRefresh(), _loadLiveHighlights()]);
  }

  @override
  Widget build(BuildContext context) {
    final ur = widget.isUr;
    final isDark = Theme.of(context).brightness == Brightness.dark;
    const midnightBg = Color(0xFF0A111F);
    const lightBg = Color(0xFFF4F7FA);
    const emeraldGlow = Color(0xFF34D399);

    final ink = isDark ? Colors.white : DisColors.ink;
    final inkMuted = isDark ? Colors.white.withValues(alpha: 0.62) : DisColors.slate500;
    final rates = homeRates(_rates);
    final emeraldInk = isDark ? emeraldGlow : DisColors.brand;

    if (widget.loading && widget.bootstrap == null) {
      return ColoredBox(
        color: isDark ? midnightBg : lightBg,
        child: const SafeArea(child: HomeSkeleton()),
      );
    }

    if (widget.bootstrap == null && widget.error != null) {
      return ColoredBox(
        color: isDark ? midnightBg : lightBg,
        child: SafeArea(
          child: Center(
            child: Padding(
              padding: const EdgeInsets.all(24),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Icon(Icons.cloud_off_rounded, size: 48, color: inkMuted),
                  const SizedBox(height: 12),
                  Text(
                    ur ? 'سرور سے رابطہ نہیں ہو سکا' : 'Could not reach Apna Dera',
                    style: TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 16),
                  ),
                  const SizedBox(height: 8),
                  Text(
                    widget.error!,
                    textAlign: TextAlign.center,
                    style: TextStyle(color: inkMuted, fontSize: 12.5),
                  ),
                  const SizedBox(height: 16),
                  FilledButton(
                    onPressed: _refreshAll,
                    child: Text(ur ? 'دوبارہ کوشش کریں' : 'Retry'),
                  ),
                ],
              ),
            ),
          ),
        ),
      );
    }

    final categories = (widget.bootstrap?['categories'] as List? ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();
    final prayer = widget.bootstrap?['prayer'] is Map
        ? Map<String, dynamic>.from(widget.bootstrap!['prayer'] as Map)
        : null;
    final weather = widget.bootstrap?['weather'] is Map
        ? Map<String, dynamic>.from(widget.bootstrap!['weather'] as Map)
        : null;
    final nextPrayer = _computeNextPrayer(prayer);
    final topPad = MediaQuery.of(context).padding.top;

    return Container(
      decoration: BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomRight,
          colors: isDark
              ? const [midnightBg, Color(0xFF0C1828), Color(0xFF0A2428)]
              : const [lightBg, Color(0xFFEEF3F7), Color(0xFFEDF7F5)],
        ),
      ),
      child: RefreshIndicator(
        onRefresh: _refreshAll,
        child: ListView(
          padding: const EdgeInsets.only(bottom: 100),
          children: [
            // 1. Seamless Indus River Photographic Hero (fades into Dark OR Light canvas)
            SizedBox(
              height: 232 + topPad,
              width: double.infinity,
              child: Stack(
                fit: StackFit.expand,
                children: [
                  Image.asset(
                    'assets/images/indus.jpg',
                    fit: BoxFit.cover,
                    errorBuilder: (_, __, ___) =>
                        Container(color: isDark ? midnightBg : DisColors.slate900),
                  ),
                  DecoratedBox(
                    decoration: BoxDecoration(
                      gradient: LinearGradient(
                        begin: Alignment.topCenter,
                        end: Alignment.bottomCenter,
                        colors: isDark
                            ? const [
                                Color(0x4D0A111F),
                                Color(0x220A111F),
                                Color(0xE00A111F),
                                midnightBg,
                              ]
                            : const [
                                Color(0x550F172A),
                                Color(0x280F172A),
                                Color(0xB80F172A),
                                Color(0xF00F172A),
                              ],
                        stops: const [0.0, 0.36, 0.78, 1.0],
                      ),
                    ),
                  ),
                  Padding(
                    padding: EdgeInsets.fromLTRB(16, topPad + 10, 16, 18),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          children: [
                            _glassIcon(
                              icon: Icons.menu_rounded,
                              onTap: widget.onOpenDrawer,
                            ),
                            const Spacer(),
                            _glassPill(
                              label: ur ? 'EN' : 'اردو',
                              onTap: () {
                                HapticFeedback.selectionClick();
                                widget.onToggleLang();
                              },
                            ),
                            const SizedBox(width: 8),
                            _glassIcon(
                              icon: widget.isLoggedIn
                                  ? Icons.person_rounded
                                  : Icons.person_outline_rounded,
                              onTap: widget.onOpenAccount,
                            ),
                          ],
                        ),
                        const Spacer(),
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.end,
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    ur ? 'ڈیرہ اسماعیل خان' : 'Dera Ismail Khan',
                                    style: const TextStyle(
                                      color: Colors.white,
                                      fontSize: 27,
                                      fontWeight: FontWeight.w800,
                                      letterSpacing: -0.6,
                                      height: 1.12,
                                    ),
                                  ),
                                  const SizedBox(height: 4),
                                  Row(
                                    children: [
                                      Icon(
                                        Icons.location_on_outlined,
                                        size: 13.5,
                                        color: Colors.white.withValues(alpha: 0.78),
                                      ),
                                      const SizedBox(width: 4),
                                      Expanded(
                                        child: Text(
                                          ur
                                              ? 'خیبر پختونخوا • دریائے سندھ کا شہر'
                                              : 'Khyber Pakhtunkhwa • Indus River City',
                                          maxLines: 1,
                                          overflow: TextOverflow.ellipsis,
                                          style: TextStyle(
                                            color: Colors.white.withValues(alpha: 0.78),
                                            fontSize: 12,
                                            fontWeight: FontWeight.w500,
                                          ),
                                        ),
                                      ),
                                    ],
                                  ),
                                ],
                              ),
                            ),
                            if (weather != null && weather['temp'] != null)
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 11,
                                  vertical: 7,
                                ),
                                decoration: BoxDecoration(
                                  color: Colors.white.withValues(alpha: 0.16),
                                  borderRadius: BorderRadius.circular(14),
                                  border: Border.all(
                                    color: Colors.white.withValues(alpha: 0.24),
                                  ),
                                ),
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.end,
                                  children: [
                                    Row(
                                      mainAxisSize: MainAxisSize.min,
                                      children: [
                                        const Icon(
                                          Icons.wb_sunny_rounded,
                                          color: Color(0xFFFDE68A),
                                          size: 14,
                                        ),
                                        const SizedBox(width: 4),
                                        Text(
                                          '${(weather['temp'] as num).round()}°C',
                                          style: const TextStyle(
                                            color: Colors.white,
                                            fontWeight: FontWeight.w800,
                                            fontSize: 13.5,
                                          ),
                                        ),
                                      ],
                                    ),
                                    if (weather['label'] != null)
                                      Text(
                                        weather['label'].toString(),
                                        style: TextStyle(
                                          color: Colors.white.withValues(alpha: 0.8),
                                          fontSize: 10,
                                          fontWeight: FontWeight.w500,
                                        ),
                                      ),
                                  ],
                                ),
                              ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),

            // 2. Frosted Pill Search Bar (Light White Glass / Dark Frosted Glass)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
              child: Material(
                color: isDark ? Colors.white.withValues(alpha: 0.08) : Colors.white,
                borderRadius: BorderRadius.circular(26),
                elevation: isDark ? 0 : 4,
                shadowColor: DisColors.slate900.withValues(alpha: 0.07),
                child: InkWell(
                  borderRadius: BorderRadius.circular(26),
                  onTap: () => widget.onOpenDirectory(null, null),
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(26),
                      border: Border.all(
                        color: isDark
                            ? Colors.white.withValues(alpha: 0.14)
                            : const Color(0xFFE2E8F0),
                      ),
                    ),
                    child: Row(
                      children: [
                        Icon(Icons.search_rounded, color: inkMuted, size: 20),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            ur
                                ? 'دکانیں، ڈاکٹر، فارمیسی، خدمات تلاش کریں...'
                                : 'Search places, doctors, pharmacies, services...',
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: TextStyle(color: inkMuted, fontSize: 13.5),
                          ),
                        ),
                        GestureDetector(
                          onTap: widget.onOpenAsk,
                          child: const Icon(
                            Icons.mic_none_rounded,
                            color: Color(0xFFF59E0B),
                            size: 20,
                          ),
                        ),
                        const SizedBox(width: 10),
                        Icon(
                          Icons.near_me_outlined,
                          color: isDark ? const Color(0xFF38BDF8) : DisColors.blue,
                          size: 19,
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),

            // 3. Offline Banner
            if (widget.offline)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 10, 16, 0),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
                  decoration: BoxDecoration(
                    color: isDark
                        ? const Color(0xFFF59E0B).withValues(alpha: 0.14)
                        : DisColors.amberSoft,
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(
                      color: const Color(0xFFF59E0B).withValues(alpha: 0.35),
                    ),
                  ),
                  child: Row(
                    children: [
                      Icon(
                        Icons.wifi_off_rounded,
                        size: 15,
                        color: isDark ? const Color(0xFFFBBF24) : DisColors.amber,
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          ur
                              ? 'آف لائن — محفوظ شدہ ڈیٹا دکھایا جا رہا ہے'
                              : 'Offline — showing cached data',
                          style: TextStyle(
                            color: isDark ? const Color(0xFFFDE68A) : DisColors.amber,
                            fontSize: 12.5,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ),

            const SizedBox(height: 14),

            // 4. Category Pills (Theme-Aware Glass)
            SizedBox(
              height: 42,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 16),
                itemCount: categories.length,
                separatorBuilder: (_, __) => const SizedBox(width: 8),
                itemBuilder: (_, i) {
                  final c = categories[i];
                  final slug = c['slug']?.toString() ?? '';
                  final icon = c['icon']?.toString() ?? slug;
                  final style = disCategoryStyle(icon);
                  final label = ur && (c['name_ur']?.toString().isNotEmpty ?? false)
                      ? c['name_ur'].toString()
                      : (c['name_en']?.toString() ?? slug);

                  return Material(
                    color: isDark ? Colors.white.withValues(alpha: 0.07) : Colors.white,
                    borderRadius: BorderRadius.circular(14),
                    child: InkWell(
                      borderRadius: BorderRadius.circular(14),
                      onTap: () => widget.onOpenDirectory(slug, null),
                      child: Container(
                        padding: const EdgeInsets.symmetric(horizontal: 13),
                        decoration: BoxDecoration(
                          borderRadius: BorderRadius.circular(14),
                          border: Border.all(
                            color: isDark
                                ? Colors.white.withValues(alpha: 0.12)
                                : const Color(0xFFE2E8F0),
                          ),
                        ),
                        child: Row(
                          children: [
                            Icon(style.icon, size: 17, color: style.fg),
                            const SizedBox(width: 7),
                            Text(
                              label,
                              style: TextStyle(
                                fontSize: 13,
                                fontWeight: FontWeight.w600,
                                color: ink,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  );
                },
              ),
            ),

            const SizedBox(height: 16),

            if (widget.onOpenRamadan != null)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                child: _glassCard(
                  context,
                  onTap: widget.onOpenRamadan!,
                  child: Row(
                    children: [
                      Icon(Icons.nights_stay_outlined, size: 20, color: emeraldInk),
                      const SizedBox(width: 10),
                      Expanded(
                        child: Text(ur ? 'رمضان: سحری اور افطار کے اوقات' : 'Ramadan: sehri and iftar times', style: TextStyle(color: ink, fontWeight: FontWeight.w700)),
                      ),
                      Icon(Icons.chevron_right_rounded, color: inkMuted),
                    ],
                  ),
                ),
              ),

            // 5. Next Prayer + Blood Bank Bento Row
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Row(
                children: [
                  if (nextPrayer != null)
                    Expanded(
                      child: _glassCard(
                        context,
                        onTap: widget.onOpenPrayer,
                        gradient: LinearGradient(
                          begin: Alignment.topLeft,
                          end: Alignment.bottomRight,
                          colors: isDark
                              ? [
                                  const Color(0xFF4F46E5).withValues(alpha: 0.24),
                                  Colors.white.withValues(alpha: 0.05),
                                ]
                              : const [Color(0xFFEEF2FF), Color(0xFFFFFFFF)],
                        ),
                        borderColor: isDark
                            ? const Color(0xFF818CF8).withValues(alpha: 0.28)
                            : const Color(0xFFC7D2FE),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Icon(
                                  Icons.nights_stay_rounded,
                                  size: 15,
                                  color: isDark
                                      ? const Color(0xFFA5B4FC)
                                      : const Color(0xFF4338CA),
                                ),
                                const SizedBox(width: 6),
                                Text(
                                  ur ? 'اگلی نماز' : 'Next Prayer',
                                  style: TextStyle(
                                    color: inkMuted,
                                    fontSize: 12,
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 12),
                            Text(
                              '${nextPrayer['name']} • ${nextPrayer['time']}',
                              style: TextStyle(
                                color: ink,
                                fontSize: 16.5,
                                fontWeight: FontWeight.w800,
                                letterSpacing: -0.3,
                              ),
                            ),
                            const SizedBox(height: 4),
                            Text(
                              nextPrayer['in'] ?? '',
                              style: TextStyle(
                                color: emeraldInk,
                                fontSize: 12.5,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  if (nextPrayer != null) const SizedBox(width: 10),
                  Expanded(
                    child: _glassCard(
                      context,
                      onTap: () => widget.onOpenCommunity(1),
                      gradient: LinearGradient(
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                        colors: isDark
                            ? [
                                const Color(0xFFDC2626).withValues(alpha: 0.22),
                                Colors.white.withValues(alpha: 0.05),
                              ]
                            : const [Color(0xFFFFF1F2), Color(0xFFFFFFFF)],
                      ),
                      borderColor: isDark
                          ? const Color(0xFFF87171).withValues(alpha: 0.28)
                          : const Color(0xFFFECDD3),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            children: [
                              Icon(
                                Icons.water_drop_rounded,
                                size: 15,
                                color: isDark ? const Color(0xFFF87171) : DisColors.danger,
                              ),
                              const SizedBox(width: 6),
                              Text(
                                ur ? 'خون عطیہ' : 'Blood Bank',
                                style: TextStyle(
                                  color: inkMuted,
                                  fontSize: 12,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            ],
                          ),
                          const SizedBox(height: 12),
                          Text(
                            ur ? 'عطیہ دہندگان' : 'Find Donors',
                            style: TextStyle(
                              color: ink,
                              fontSize: 16.5,
                              fontWeight: FontWeight.w800,
                              letterSpacing: -0.3,
                            ),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            'A+, B+, O+, AB+',
                            style: TextStyle(
                              color: isDark ? const Color(0xFFFCA5A5) : DisColors.danger,
                              fontSize: 12,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),

            const SizedBox(height: 14),

            // 6. Luminous Neon-Bordered Ask DIS Assistant Card
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: GestureDetector(
                onTap: widget.onOpenAsk,
                child: Container(
                  padding: const EdgeInsets.all(1.5),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(22),
                    gradient: const LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [
                        Color(0xFF34D399),
                        Color(0xFF38BDF8),
                        Color(0xFF6366F1),
                        Color(0xFF34D399),
                      ],
                    ),
                    boxShadow: [
                      BoxShadow(
                        color: emeraldGlow.withValues(alpha: isDark ? 0.22 : 0.14),
                        blurRadius: 16,
                        offset: const Offset(0, 6),
                      ),
                    ],
                  ),
                  child: Container(
                    padding: const EdgeInsets.fromLTRB(12, 14, 14, 14),
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(20.5),
                      gradient: LinearGradient(
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                        colors: isDark
                            ? const [Color(0xFF0E2530), Color(0xFF101B2E)]
                            : const [Color(0xFF0F172A), Color(0xFF16253A)],
                      ),
                    ),
                    child: Row(
                      children: [
                        const LeharOrb(size: 60),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      ur ? 'لہر سے پوچھیں' : 'Ask Lehar',
                                      style: const TextStyle(
                                        color: Colors.white,
                                        fontWeight: FontWeight.w800,
                                        fontSize: 16,
                                      ),
                                    ),
                                  ),
                                  Container(
                                    padding: const EdgeInsets.symmetric(
                                      horizontal: 7,
                                      vertical: 2,
                                    ),
                                    decoration: BoxDecoration(
                                      color: Colors.white.withValues(alpha: 0.12),
                                      borderRadius: BorderRadius.circular(8),
                                      border: Border.all(
                                        color: Colors.white.withValues(alpha: 0.16),
                                      ),
                                    ),
                                    child: const Text(
                                      'AI Powered',
                                      style: TextStyle(
                                        color: Colors.white70,
                                        fontSize: 9.5,
                                        fontWeight: FontWeight.w700,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 4),
                              Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      ur
                                          ? 'دکانوں، ریٹس اور معلومات کے لیے بولیں یا لکھیں'
                                          : 'Voice & chat for shops, rates, services & info',
                                      style: TextStyle(
                                        color: Colors.white.withValues(alpha: 0.72),
                                        fontSize: 12,
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 6),
                                  const Icon(
                                    Icons.arrow_forward_rounded,
                                    color: Color(0xFF38BDF8),
                                    size: 19,
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),

            const SizedBox(height: 14),

            // 7. Local Jobs & Notices Row
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Row(
                children: [
                  Expanded(
                    child: _glassCard(
                      context,
                      onTap: () => widget.onOpenCommunity(2),
                      child: Row(
                        children: [
                          Icon(
                            Icons.work_outline_rounded,
                            size: 20,
                            color: isDark ? const Color(0xFF60A5FA) : DisColors.blue,
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  ur ? 'مقامی ملازمتیں' : 'Local Jobs',
                                  style: TextStyle(
                                    color: ink,
                                    fontWeight: FontWeight.w700,
                                    fontSize: 13.5,
                                  ),
                                ),
                                Text(
                                  ur ? 'فہرست دیکھیں' : 'Browse listings',
                                  style: TextStyle(color: inkMuted, fontSize: 11),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: _glassCard(
                      context,
                      onTap: () => widget.onOpenCommunity(3),
                      child: Row(
                        children: [
                          Icon(
                            Icons.campaign_outlined,
                            size: 20,
                            color: isDark ? const Color(0xFFFB923C) : DisColors.amber,
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  ur ? 'اعلانات' : 'Notices',
                                  style: TextStyle(
                                    color: ink,
                                    fontWeight: FontWeight.w700,
                                    fontSize: 13.5,
                                  ),
                                ),
                                Text(
                                  ur ? 'تازہ اپڈیٹس' : 'Updates & alerts',
                                  style: TextStyle(color: inkMuted, fontSize: 11),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),

            // Paid home banner, labelled "Sponsored" by the card
            if (widget.bootstrap?['sponsor'] is Map) ...[
              const SizedBox(height: 22),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: BusinessCard(
                  item: {...Map<String, dynamic>.from(widget.bootstrap!['sponsor'] as Map), 'open': null}, // may be saved from earlier
                  isUr: ur,
                  api: widget.api,
                ),
              ),
            ],

            // 8. Live Popular Places Carousel
            if (_featured.isNotEmpty) ...[
              const SizedBox(height: 22),
              _sectionHeader(
                context,
                title: ur ? 'مشہور مقامات' : 'Popular in D.I. Khan',
                action: ur ? 'سب دیکھیں' : 'Explore all',
                onAction: () => widget.onOpenDirectory(null, null),
              ),
              const SizedBox(height: 10),
              SizedBox(
                height: 142,
                child: ListView.separated(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  itemCount: _featured.length,
                  separatorBuilder: (_, __) => const SizedBox(width: 10),
                  itemBuilder: (_, i) {
                    final b = _featured[i];
                    final phone = b['phone']?.toString();
                    final cat = b['category']?.toString() ?? '';
                    return SizedBox(
                      width: 226,
                      child: _glassCard(
                        context,
                        onTap: () => widget.onOpenDirectory(cat, null),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Icon(disCategoryIcon(cat), size: 15, color: emeraldInk),
                                const SizedBox(width: 6),
                                Expanded(
                                  child: Text(
                                    b['category_label']?.toString() ?? cat,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(
                                      fontSize: 11.5,
                                      fontWeight: FontWeight.w700,
                                      color: emeraldInk,
                                    ),
                                  ),
                                ),
                                if (b['sponsored'] == true) SponsoredTag(isUr: ur),
                                if (b['verified'] == true)
                                  Icon(
                                    Icons.verified_rounded,
                                    size: 15,
                                    color: isDark ? const Color(0xFF60A5FA) : DisColors.blue,
                                  ),
                              ],
                            ),
                            const SizedBox(height: 8),
                            Text(
                              b['name']?.toString() ?? '',
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                color: ink,
                                fontWeight: FontWeight.w800,
                                fontSize: 14.5,
                                height: 1.2,
                              ),
                            ),
                            const Spacer(),
                            Row(
                              children: [
                                Expanded(
                                  child: Text(
                                    b['area']?.toString() ?? 'D.I. Khan',
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: TextStyle(color: inkMuted, fontSize: 12),
                                  ),
                                ),
                                if (phone != null && phone.isNotEmpty)
                                  GestureDetector(
                                    onTap: () {
                                      final id = (b['id'] as num?)?.toInt() ?? 0;
                                      if (id > 0) widget.api.recordListingClick(id);
                                      DisLauncher.call(phone);
                                    },
                                    child: Container(
                                      padding: const EdgeInsets.symmetric(
                                        horizontal: 10,
                                        vertical: 5,
                                      ),
                                      decoration: BoxDecoration(
                                        color: isDark
                                            ? emeraldGlow.withValues(alpha: 0.18)
                                            : DisColors.brandSoft,
                                        borderRadius: BorderRadius.circular(8),
                                      ),
                                      child: Text(
                                        ur ? 'کال' : 'Call',
                                        style: TextStyle(
                                          color: emeraldInk,
                                          fontSize: 11.5,
                                          fontWeight: FontWeight.w700,
                                        ),
                                      ),
                                    ),
                                  ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    );
                  },
                ),
              ),
            ],

            // 9. Mandi strip: only while there are prices of the last 7 days
            if (rates.date != null) ...[
              const SizedBox(height: 22),
              _sectionHeader(
                context,
                title: homeRatesTitle(rates.date!, ur),
                action: ur ? 'مکمل فہرست' : 'Full list',
                onAction: () => widget.onOpenCommunity(0),
              ),
              const SizedBox(height: 10),
              SizedBox(
                height: 88,
                child: ListView.separated(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: 16),
                  itemCount: rates.items.length,
                  separatorBuilder: (_, __) => const SizedBox(width: 10),
                  itemBuilder: (_, i) {
                    final m = rates.items[i];
                    final name = ur ? (m['name_ur']?.toString() ?? '') : (m['name_en']?.toString() ?? '');
                    final unit = ur ? (m['unit_ur']?.toString() ?? '') : (m['unit_en']?.toString() ?? '');
                    return SizedBox(
                      width: 132,
                      child: _glassCard(
                        context,
                        onTap: () => widget.onOpenCommunity(0),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text(
                              name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                color: ink,
                                fontWeight: FontWeight.w700,
                                fontSize: 13,
                              ),
                            ),
                            Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  ur ? '${ltr(m['range'])} روپے' : 'Rs ${m['range']}',
                                  style: TextStyle(
                                    color: emeraldInk,
                                    fontWeight: FontWeight.w800,
                                    fontSize: 14,
                                  ),
                                ),
                                Text(
                                  unit,
                                  style: TextStyle(color: inkMuted, fontSize: 10.5),
                                ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    );
                  },
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _glassIcon({required IconData icon, required VoidCallback onTap}) {
    return Material(
      color: Colors.black.withValues(alpha: 0.28),
      shape: const CircleBorder(),
      child: InkWell(
        customBorder: const CircleBorder(),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(9),
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            border: Border.all(color: Colors.white.withValues(alpha: 0.24)),
          ),
          child: Icon(icon, color: Colors.white, size: 20),
        ),
      ),
    );
  }

  Widget _glassPill({required String label, required VoidCallback onTap}) {
    return Material(
      color: Colors.black.withValues(alpha: 0.28),
      borderRadius: BorderRadius.circular(20),
      child: InkWell(
        borderRadius: BorderRadius.circular(20),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 7),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: Colors.white.withValues(alpha: 0.24)),
          ),
          child: Text(
            label,
            style: const TextStyle(
              color: Colors.white,
              fontWeight: FontWeight.w700,
              fontSize: 12.5,
            ),
          ),
        ),
      ),
    );
  }

  Widget _glassCard(
    BuildContext context, {
    required Widget child,
    VoidCallback? onTap,
    Gradient? gradient,
    Color? borderColor,
  }) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return Material(
      color: Colors.transparent,
      borderRadius: BorderRadius.circular(18),
      child: InkWell(
        borderRadius: BorderRadius.circular(18),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: gradient == null
                ? (isDark ? Colors.white.withValues(alpha: 0.06) : Colors.white)
                : null,
            gradient: gradient,
            borderRadius: BorderRadius.circular(18),
            border: Border.all(
              color: borderColor ??
                  (isDark
                      ? Colors.white.withValues(alpha: 0.12)
                      : const Color(0xFFE2E8F0)),
            ),
            boxShadow: isDark
                ? null
                : [
                    BoxShadow(
                      color: DisColors.slate900.withValues(alpha: 0.04),
                      blurRadius: 10,
                      offset: const Offset(0, 3),
                    ),
                  ],
          ),
          child: child,
        ),
      ),
    );
  }

  Widget _sectionHeader(
    BuildContext context, {
    required String title,
    required String action,
    required VoidCallback onAction,
  }) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Expanded(child: Text(
            title,
            style: TextStyle(
              color: isDark ? Colors.white : DisColors.ink,
              fontWeight: FontWeight.w800,
              fontSize: 16.5,
              letterSpacing: -0.3,
            ),
          )),
          GestureDetector(
            onTap: onAction,
            child: Text(
              action,
              style: TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w700,
                color: isDark ? const Color(0xFF34D399) : DisColors.brand,
              ),
            ),
          ),
        ],
      ),
    );
  }

  Map<String, String>? _computeNextPrayer(Map<String, dynamic>? prayer) {
    final today = prayer?['today'];
    if (today is! Map) return null;
    final hanafi = today['hanafi'];
    if (hanafi is! Map) return null;

    final now = DateTime.now();
    final nowMin = now.hour * 60 + now.minute;
    const order = ['Fajr', 'Dhuhr', 'Asr', 'Maghrib', 'Isha'];
    for (final name in order) {
      final raw = hanafi[name]?.toString();
      if (raw == null || !raw.contains(':')) continue;
      final parts = raw.split(':');
      final mins = (int.tryParse(parts[0]) ?? 0) * 60 + (int.tryParse(parts[1]) ?? 0);
      if (mins > nowMin) {
        final diff = mins - nowMin;
        return {'name': name, 'time': raw, 'in': diff >= 60 ? 'in ${diff ~/ 60}h ${diff % 60}m' : 'in ${diff}m'};
      }
    }
    final fajr = hanafi['Fajr']?.toString();
    if (fajr == null || !fajr.contains(':')) return null;
    final parts = fajr.split(':');
    final fMins = (int.tryParse(parts[0]) ?? 0) * 60 + (int.tryParse(parts[1]) ?? 0);
    final diff = (1440 - nowMin) + fMins;
    return {'name': 'Fajr', 'time': fajr, 'in': 'in ${diff ~/ 60}h ${diff % 60}m'};
  }
}
