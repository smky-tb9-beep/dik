import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

/// Refined DIS design system: airy neutral canvas + purposeful semantic accents.
class DisColors {
  // Primary brand accent (used sparingly for key CTAs & brand mark)
  static const Color brand = Color(0xFF0B6B4F);
  static const Color brandDark = Color(0xFF084C38);
  static const Color brandDeep = Color(0xFF06392A);
  static const Color brandSoft = Color(0xFFE9F5F0);

  // Midnight slate for AI & Prayer feature cards (high contrast, zero green fatigue)
  static const Color slate900 = Color(0xFF0F172A);
  static const Color slate800 = Color(0xFF1E293B);
  static const Color slate700 = Color(0xFF334155);
  static const Color slate500 = Color(0xFF64748B);
  static const Color slate400 = Color(0xFF94A3B8);

  // AI Orb glow
  static const Color orb1 = Color(0xFF0F172A);
  static const Color orb2 = Color(0xFF10B981);
  static const Color orb3 = Color(0xFF5EEAD4);

  // Neutrals
  static const Color ink = Color(0xFF0F172A);
  static const Color ink2 = Color(0xFF475569);
  static const Color ink3 = Color(0xFF64748B);
  static const Color line = Color(0xFFE2E8F0);
  static const Color bg = Color(0xFFF8FAFC);
  static const Color surface = Color(0xFFFFFFFF);

  // Semantic accents
  static const Color amber = Color(0xFFD97706);
  static const Color amberSoft = Color(0xFFFEF3C7);
  static const Color danger = Color(0xFFDC2626);
  static const Color dangerSoft = Color(0xFFFEE2E2);
  static const Color blue = Color(0xFF2563EB);
  static const Color blueSoft = Color(0xFFEFF6FF);
  static const Color violet = Color(0xFF7C3AED);
  static const Color violetSoft = Color(0xFFF5F3FF);
  static const Color orange = Color(0xFFEA580C);
  static const Color orangeSoft = Color(0xFFFFF7ED);
  static const Color teal = Color(0xFF0D9488);
  static const Color tealSoft = Color(0xFFF0FDFA);
  static const Color whatsapp = Color(0xFF16A34A);

  // Dark mode surfaces
  static const Color darkBg = Color(0xFF0B1117);
  static const Color darkSurface = Color(0xFF131B24);
  static const Color darkLine = Color(0xFF24303F);
}

class CategoryStyle {
  final IconData icon;
  final Color fg;
  final Color bg;
  const CategoryStyle(this.icon, this.fg, this.bg);
}

/// Gives every business category a distinct, tasteful color & icon identity.
CategoryStyle disCategoryStyle(String? slug) {
  switch (slug) {
    case 'stethoscope':
    case 'doctor':
      return const CategoryStyle(
        Icons.medical_services_rounded,
        Color(0xFF0284C7),
        Color(0xFFE0F2FE),
      );
    case 'hospital':
      return const CategoryStyle(
        Icons.local_hospital_rounded,
        Color(0xFFDC2626),
        Color(0xFFFEE2E2),
      );
    case 'pill':
    case 'pharmacy':
      return const CategoryStyle(
        Icons.medication_rounded,
        Color(0xFF0D9488),
        Color(0xFFCCFBF1),
      );
    case 'school':
      return const CategoryStyle(
        Icons.school_rounded,
        Color(0xFF4F46E5),
        Color(0xFFE0E7FF),
      );
    case 'graduation-cap':
    case 'college':
      return const CategoryStyle(
        Icons.account_balance_rounded,
        Color(0xFF7C3AED),
        Color(0xFFEDE9FE),
      );
    case 'landmark':
    case 'bank':
      return const CategoryStyle(
        Icons.account_balance_wallet_rounded,
        Color(0xFF1D4ED8),
        Color(0xFFDBEAFE),
      );
    case 'utensils':
    case 'restaurant':
      return const CategoryStyle(
        Icons.restaurant_rounded,
        Color(0xFFEA580C),
        Color(0xFFFFEDD5),
      );
    case 'shopping-basket':
    case 'grocery':
      return const CategoryStyle(
        Icons.shopping_basket_rounded,
        Color(0xFF059669),
        Color(0xFFD1FAE5),
      );
    case 'shirt':
    case 'clothing':
      return const CategoryStyle(
        Icons.checkroom_rounded,
        Color(0xFFDB2777),
        Color(0xFFFCE7F3),
      );
    case 'smartphone':
    case 'mobile':
      return const CategoryStyle(
        Icons.smartphone_rounded,
        Color(0xFF2563EB),
        Color(0xFFDBEAFE),
      );
    case 'tv':
    case 'electronics':
      return const CategoryStyle(
        Icons.tv_rounded,
        Color(0xFF475569),
        Color(0xFFE2E8F0),
      );
    case 'wrench':
    case 'hardware':
      return const CategoryStyle(
        Icons.handyman_rounded,
        Color(0xFFB45309),
        Color(0xFFFEF3C7),
      );
    case 'scissors':
    case 'beauty':
      return const CategoryStyle(
        Icons.content_cut_rounded,
        Color(0xFFC026D3),
        Color(0xFFFAE8FF),
      );
    case 'moon-star':
    case 'mosque':
      return const CategoryStyle(
        Icons.mosque_rounded,
        Color(0xFF0B6B4F),
        Color(0xFFD1FAE5),
      );
    case 'building-2':
    case 'government':
      return const CategoryStyle(
        Icons.location_city_rounded,
        Color(0xFF334155),
        Color(0xFFE2E8F0),
      );
    case 'fuel':
    case 'transport':
      return const CategoryStyle(
        Icons.local_gas_station_rounded,
        Color(0xFFD97706),
        Color(0xFFFEF3C7),
      );
    case 'bed-double':
    case 'hotel':
      return const CategoryStyle(
        Icons.hotel_rounded,
        Color(0xFF0891B2),
        Color(0xFFCFFAFE),
      );
    case 'party-popper':
    case 'hall':
      return const CategoryStyle(
        Icons.celebration_rounded,
        Color(0xFFBE185D),
        Color(0xFFFCE7F3),
      );
    case 'car':
    case 'vehicle':
      return const CategoryStyle(
        Icons.directions_car_rounded,
        Color(0xFFB91C1C),
        Color(0xFFFEE2E2),
      );
    case 'house':
    case 'property':
      return const CategoryStyle(
        Icons.house_rounded,
        Color(0xFFA16207),
        Color(0xFFFEF9C3),
      );
    case 'printer':
    case 'printing':
      return const CategoryStyle(
        Icons.print_rounded,
        Color(0xFF4338CA),
        Color(0xFFE0E7FF),
      );
    case 'solar-panel':
    case 'solar':
      return const CategoryStyle(
        Icons.solar_power_rounded,
        Color(0xFFCA8A04),
        Color(0xFFFEF9C3),
      );
    case 'dumbbell':
    case 'fitness':
      return const CategoryStyle(
        Icons.fitness_center_rounded,
        Color(0xFF15803D),
        Color(0xFFDCFCE7),
      );
    default:
      return const CategoryStyle(
        Icons.storefront_rounded,
        Color(0xFF475569),
        Color(0xFFF1F5F9),
      );
  }
}

IconData disCategoryIcon(String? slug) => disCategoryStyle(slug).icon;

class DisTheme {
  static String? _fontFamily(bool isUr) {
    return isUr
        ? GoogleFonts.notoSansArabic().fontFamily
        : GoogleFonts.plusJakartaSans().fontFamily;
  }

  static ThemeData light({bool isUr = false}) {
    final scheme = ColorScheme.fromSeed(
      seedColor: DisColors.brand,
      primary: DisColors.slate900,
      secondary: DisColors.brand,
      surface: DisColors.surface,
      brightness: Brightness.light,
    );
    return ThemeData(
      useMaterial3: true,
      fontFamily: _fontFamily(isUr),
      colorScheme: scheme,
      scaffoldBackgroundColor: const Color(0xFFF7F8FA),
      appBarTheme: const AppBarTheme(
        backgroundColor: Color(0xFFF7F8FA),
        foregroundColor: DisColors.ink,
        elevation: 0,
        scrolledUnderElevation: 0.5,
        surfaceTintColor: Colors.transparent,
        centerTitle: false,
      ),
      cardTheme: CardThemeData(
        color: DisColors.surface,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(18),
          side: const BorderSide(color: Color(0xFFEAECEF)),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: const Color(0xFFEDF0F4),
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: BorderSide.none,
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: BorderSide.none,
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: DisColors.slate900, width: 1.4),
        ),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: DisColors.surface,
        selectedColor: DisColors.slate900,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        side: const BorderSide(color: Color(0xFFE5E7EB)),
      ),
    );
  }

  static ThemeData dark({bool isUr = false}) {
    final scheme = ColorScheme.fromSeed(
      seedColor: DisColors.orb2,
      primary: Colors.white,
      secondary: DisColors.orb2,
      surface: DisColors.darkSurface,
      brightness: Brightness.dark,
    );
    return ThemeData(
      useMaterial3: true,
      fontFamily: _fontFamily(isUr),
      colorScheme: scheme,
      scaffoldBackgroundColor: DisColors.darkBg,
      appBarTheme: const AppBarTheme(
        backgroundColor: DisColors.darkBg,
        foregroundColor: Colors.white,
        elevation: 0,
        scrolledUnderElevation: 0,
        surfaceTintColor: Colors.transparent,
      ),
      cardTheme: CardThemeData(
        color: DisColors.darkSurface,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(18),
          side: const BorderSide(color: DisColors.darkLine),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: const Color(0xFF1A2430),
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: BorderSide.none,
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: BorderSide.none,
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: DisColors.orb2, width: 1.4),
        ),
      ),
    );
  }
}
