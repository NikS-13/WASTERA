import 'package:material_ui/material_ui.dart';

class WasteraColors {
  static const background = Color(0xFFF0F4EE);
  static const surface = Color(0xFFFFFFFF);
  static const surfaceSoft = Color(0xFFFBFDF9);
  static const primary = Color(0xFF23804A);
  static const primaryDeep = Color(0xFF173B29);
  static const primaryDark = Color(0xFF102D21);
  static const secondary = Color(0xFF15766C);
  static const text = Color(0xFF23392B);
  static const textSoft = Color(0xFF718174);
  static const border = Color(0xFFE0E9DD);
  static const inputBorder = Color(0xFFDCE6D9);
  static const success = Color(0xFF28643A);
  static const successSurface = Color(0xFFE5F3E5);
  static const info = Color(0xFF285F92);
  static const infoSurface = Color(0xFFE1EFFA);
  static const warning = Color(0xFF805C16);
  static const warningSurface = Color(0xFFFFF2D1);
  static const danger = Color(0xFFA4433B);
  static const dangerDeep = Color(0xFF853B39);
  static const dangerSurface = Color(0xFFFCE8E4);
  static const processing = Color(0xFF5C4C91);
  static const processingSurface = Color(0xFFEEE9FA);
}

class WasteraTheme {
  static ThemeData get light {
    final colorScheme =
        ColorScheme.fromSeed(
          seedColor: WasteraColors.primary,
          surface: WasteraColors.background,
        ).copyWith(
          primary: WasteraColors.primary,
          onPrimary: Colors.white,
          secondary: WasteraColors.secondary,
          surface: WasteraColors.background,
          onSurface: WasteraColors.text,
          error: WasteraColors.danger,
          onError: Colors.white,
        );

    return ThemeData(
      useMaterial3: true,
      colorScheme: colorScheme,
      scaffoldBackgroundColor: WasteraColors.background,
      appBarTheme: const AppBarTheme(
        backgroundColor: WasteraColors.background,
        foregroundColor: WasteraColors.text,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        titleTextStyle: TextStyle(
          color: WasteraColors.text,
          fontSize: 18,
          fontWeight: FontWeight.w700,
        ),
      ),
      textTheme: const TextTheme(
        headlineSmall: TextStyle(
          color: WasteraColors.text,
          fontSize: 24,
          fontWeight: FontWeight.w700,
          letterSpacing: -0.5,
        ),
        titleLarge: TextStyle(
          color: WasteraColors.primaryDeep,
          fontSize: 19,
          fontWeight: FontWeight.w700,
        ),
        titleMedium: TextStyle(
          color: WasteraColors.text,
          fontSize: 16,
          fontWeight: FontWeight.w700,
        ),
        bodyLarge: TextStyle(color: WasteraColors.text, fontSize: 16),
        bodyMedium: TextStyle(color: WasteraColors.text, fontSize: 14),
        bodySmall: TextStyle(color: WasteraColors.textSoft, fontSize: 12),
        labelLarge: TextStyle(fontSize: 14, fontWeight: FontWeight.w700),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: WasteraColors.surfaceSoft,
        contentPadding: const EdgeInsets.symmetric(
          horizontal: 14,
          vertical: 14,
        ),
        labelStyle: const TextStyle(color: WasteraColors.textSoft),
        hintStyle: const TextStyle(color: WasteraColors.textSoft),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(6),
          borderSide: const BorderSide(color: WasteraColors.inputBorder),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(6),
          borderSide: const BorderSide(color: WasteraColors.inputBorder),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(6),
          borderSide: const BorderSide(
            color: WasteraColors.primary,
            width: 1.5,
          ),
        ),
        errorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(6),
          borderSide: const BorderSide(color: WasteraColors.danger),
        ),
        focusedErrorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(6),
          borderSide: const BorderSide(color: WasteraColors.danger, width: 1.5),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size(0, 48),
          padding: const EdgeInsets.symmetric(horizontal: 18, vertical: 12),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(7)),
          textStyle: const TextStyle(fontWeight: FontWeight.w700),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size(0, 48),
          foregroundColor: const Color(0xFF386445),
          side: const BorderSide(color: WasteraColors.inputBorder),
          backgroundColor: const Color(0xFFF6F9F4),
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(7)),
          textStyle: const TextStyle(fontWeight: FontWeight.w700),
        ),
      ),
      floatingActionButtonTheme: FloatingActionButtonThemeData(
        backgroundColor: WasteraColors.primary,
        foregroundColor: Colors.white,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
      ),
      bottomSheetTheme: const BottomSheetThemeData(
        backgroundColor: WasteraColors.surface,
        modalBackgroundColor: WasteraColors.surface,
        showDragHandle: true,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(16)),
        ),
      ),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: WasteraColors.primaryDark,
        contentTextStyle: const TextStyle(color: Colors.white),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(7)),
      ),
      progressIndicatorTheme: const ProgressIndicatorThemeData(
        color: WasteraColors.primary,
        linearTrackColor: WasteraColors.border,
      ),
      dividerTheme: const DividerThemeData(
        color: WasteraColors.border,
        space: 1,
        thickness: 1,
      ),
      visualDensity: VisualDensity.standard,
    );
  }
}
