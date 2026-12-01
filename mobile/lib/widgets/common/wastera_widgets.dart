import 'package:material_ui/material_ui.dart';
import 'package:mobile/theme/wastera_theme.dart';

class WasteraAppBar extends StatelessWidget implements PreferredSizeWidget {
  const WasteraAppBar({
    super.key,
    required this.title,
    this.subtitle,
    this.actions = const [],
    this.leading,
    this.automaticallyImplyLeading = true,
  });

  final String title;
  final String? subtitle;
  final List<Widget> actions;
  final Widget? leading;
  final bool automaticallyImplyLeading;

  @override
  Size get preferredSize => const Size.fromHeight(kToolbarHeight);

  @override
  Widget build(BuildContext context) {
    final canPop = Navigator.of(context).canPop();
    return AppBar(
      title: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(title),
          if (subtitle != null)
            Text(
              subtitle!,
              style: Theme.of(context).textTheme.bodySmall?.copyWith(
                fontSize: 10,
                fontWeight: FontWeight.w600,
                letterSpacing: 0.3,
              ),
            ),
        ],
      ),
      actions: actions,
      leading:
          leading ??
          (canPop && automaticallyImplyLeading
              ? BackButton(onPressed: () => Navigator.of(context).maybePop())
              : null),
      automaticallyImplyLeading: automaticallyImplyLeading,
    );
  }
}

class WasteraPanel extends StatelessWidget {
  const WasteraPanel({
    super.key,
    required this.child,
    this.padding = const EdgeInsets.all(16),
    this.margin,
    this.gradient,
  });

  final Widget child;
  final EdgeInsetsGeometry padding;
  final EdgeInsetsGeometry? margin;
  final Gradient? gradient;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: margin,
      padding: padding,
      decoration: BoxDecoration(
        gradient:
            gradient ??
            const LinearGradient(
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
              colors: [WasteraColors.surface, Color(0xFFF5F8F2)],
            ),
        border: Border.all(color: WasteraColors.border),
        borderRadius: BorderRadius.circular(10),
        boxShadow: const [
          BoxShadow(
            color: Color(0x09233F27),
            blurRadius: 20,
            offset: Offset(0, 8),
          ),
        ],
      ),
      child: child,
    );
  }
}

class WasteraSectionHeader extends StatelessWidget {
  const WasteraSectionHeader({
    super.key,
    required this.title,
    this.eyebrow,
    this.subtitle,
    this.trailing,
  });

  final String title;
  final String? eyebrow;
  final String? subtitle;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (eyebrow != null) ...[
                Text(
                  eyebrow!.toUpperCase(),
                  style: Theme.of(context).textTheme.labelSmall?.copyWith(
                    color: WasteraColors.primary,
                    fontSize: 10,
                    fontWeight: FontWeight.w800,
                    letterSpacing: 0.8,
                  ),
                ),
                const SizedBox(height: 4),
              ],
              Text(title, style: Theme.of(context).textTheme.titleLarge),
              if (subtitle != null) ...[
                const SizedBox(height: 5),
                Text(subtitle!, style: Theme.of(context).textTheme.bodySmall),
              ],
            ],
          ),
        ),
        if (trailing != null) ...[const SizedBox(width: 8), trailing!],
      ],
    );
  }
}

class WasteraMetricCard extends StatelessWidget {
  const WasteraMetricCard({
    super.key,
    required this.label,
    required this.value,
    this.note,
    this.icon = Icons.analytics_outlined,
  });

  final String label;
  final String value;
  final String? note;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return WasteraPanel(
      padding: const EdgeInsets.all(15),
      child: ConstrainedBox(
        constraints: const BoxConstraints(minHeight: 112),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(
                    label,
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(fontWeight: FontWeight.w600),
                  ),
                ),
                Icon(icon, size: 19, color: WasteraColors.secondary),
              ],
            ),
            const SizedBox(height: 10),
            Text(
              value,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: Theme.of(context).textTheme.headlineSmall
                  ?.copyWith(color: const Color(0xFF1D5934), fontSize: 27),
            ),
            if (note != null) ...[
              const SizedBox(height: 4),
              Text(note!, style: Theme.of(context).textTheme.bodySmall),
            ],
          ],
        ),
      ),
    );
  }
}

class WasteraStatusBadge extends StatelessWidget {
  const WasteraStatusBadge({super.key, required this.status});

  final String status;

  @override
  Widget build(BuildContext context) {
    final (label, foreground, background) = _statusStyle(status);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 5),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(15),
      ),
      child: Text(
        label,
        textAlign: TextAlign.center,
        style: TextStyle(
          color: foreground,
          fontSize: 11,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }
}

class WasteraLoadingState extends StatelessWidget {
  const WasteraLoadingState({super.key, this.message = 'Memuat data...'});

  final String message;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const CircularProgressIndicator(),
            const SizedBox(height: 14),
            Text(message, textAlign: TextAlign.center),
          ],
        ),
      ),
    );
  }
}

class WasteraEmptyState extends StatelessWidget {
  const WasteraEmptyState({
    super.key,
    required this.title,
    this.message,
    this.icon = Icons.inbox_outlined,
  });

  final String title;
  final String? message;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    return WasteraPanel(
      child: Column(
        children: [
          Icon(icon, size: 34, color: const Color(0xFF67A775)),
          const SizedBox(height: 10),
          Text(
            title,
            textAlign: TextAlign.center,
            style: Theme.of(context).textTheme.titleMedium,
          ),
          if (message != null) ...[
            const SizedBox(height: 5),
            Text(
              message!,
              textAlign: TextAlign.center,
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ],
        ],
      ),
    );
  }
}

class WasteraErrorState extends StatelessWidget {
  const WasteraErrorState({
    super.key,
    required this.message,
    this.title = 'Terjadi kendala',
    this.onRetry,
  });

  final String title;
  final String message;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    return WasteraPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              const Icon(Icons.error_outline, color: WasteraColors.danger),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  title,
                  style: Theme.of(context).textTheme.titleMedium,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(message, style: Theme.of(context).textTheme.bodyMedium),
          if (onRetry != null) ...[
            const SizedBox(height: 12),
            WasteraSecondaryButton(
              label: 'Coba lagi',
              icon: const Icon(Icons.refresh),
              onPressed: onRetry,
            ),
          ],
        ],
      ),
    );
  }
}

class WasteraPrimaryButton extends StatelessWidget {
  const WasteraPrimaryButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.icon,
    this.isLoading = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final Widget? icon;
  final bool isLoading;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: double.infinity,
      child: FilledButton(
        onPressed: isLoading ? null : onPressed,
        child: _ButtonContent(
          label: label,
          icon: icon,
          isLoading: isLoading,
          color: Theme.of(context).colorScheme.onPrimary,
        ),
      ),
    );
  }
}

class WasteraSecondaryButton extends StatelessWidget {
  const WasteraSecondaryButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.icon,
  });

  final String label;
  final VoidCallback? onPressed;
  final Widget? icon;

  @override
  Widget build(BuildContext context) {
    return OutlinedButton(
      onPressed: onPressed,
      child: _ButtonContent(
        label: label,
        icon: icon,
        color: WasteraColors.primaryDeep,
      ),
    );
  }
}

class WasteraDangerButton extends StatelessWidget {
  const WasteraDangerButton({
    super.key,
    required this.label,
    required this.onPressed,
    this.icon,
    this.isLoading = false,
  });

  final String label;
  final VoidCallback? onPressed;
  final Widget? icon;
  final bool isLoading;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: double.infinity,
      child: FilledButton(
        style: FilledButton.styleFrom(
          backgroundColor: WasteraColors.danger,
          foregroundColor: Colors.white,
          minimumSize: const Size(0, 48),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(7)),
        ),
        onPressed: isLoading ? null : onPressed,
        child: _ButtonContent(
          label: label,
          icon: icon,
          isLoading: isLoading,
          color: Colors.white,
        ),
      ),
    );
  }
}

class _ButtonContent extends StatelessWidget {
  const _ButtonContent({
    required this.label,
    required this.color,
    this.icon,
    this.isLoading = false,
  });

  final String label;
  final Color color;
  final Widget? icon;
  final bool isLoading;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      mainAxisAlignment: MainAxisAlignment.center,
      children: [
        if (isLoading)
          SizedBox(
            width: 18,
            height: 18,
            child: CircularProgressIndicator(strokeWidth: 2, color: color),
          )
        else if (icon != null)
          IconTheme(
            data: IconThemeData(color: color, size: 19),
            child: icon!,
          ),
        if (isLoading || icon != null) const SizedBox(width: 9),
        Flexible(child: Text(label, textAlign: TextAlign.center)),
      ],
    );
  }
}

class WasteraSearchField extends StatelessWidget {
  const WasteraSearchField({
    super.key,
    required this.controller,
    required this.label,
    required this.onSubmitted,
    required this.onSearch,
  });

  final TextEditingController controller;
  final String label;
  final ValueChanged<String> onSubmitted;
  final VoidCallback onSearch;

  @override
  Widget build(BuildContext context) {
    return TextField(
      controller: controller,
      textInputAction: TextInputAction.search,
      onSubmitted: onSubmitted,
      decoration: InputDecoration(
        labelText: label,
        prefixIcon: const Icon(Icons.search),
        suffixIcon: IconButton(
          onPressed: onSearch,
          tooltip: 'Cari',
          icon: const Icon(Icons.arrow_forward),
        ),
      ),
    );
  }
}

class WasteraDropdownField<T> extends StatelessWidget {
  const WasteraDropdownField({
    super.key,
    required this.label,
    required this.value,
    required this.items,
    required this.onChanged,
    this.validator,
    this.enabled = true,
  });

  final String label;
  final T? value;
  final List<DropdownMenuItem<T>> items;
  final ValueChanged<T?>? onChanged;
  final FormFieldValidator<T>? validator;
  final bool enabled;

  @override
  Widget build(BuildContext context) {
    return DropdownButtonFormField<T>(
      initialValue: value,
      decoration: InputDecoration(labelText: label),
      items: items,
      validator: validator,
      onChanged: enabled ? onChanged : null,
    );
  }
}

class WasteraDateTimeField extends StatelessWidget {
  const WasteraDateTimeField({
    super.key,
    required this.controller,
    required this.label,
    required this.validator,
    this.helperText,
    this.enabled = true,
  });

  final TextEditingController controller;
  final String label;
  final String? helperText;
  final FormFieldValidator<String>? validator;
  final bool enabled;

  Future<void> _selectDateTime(BuildContext context) async {
    final jakartaNow = DateTime.now().toUtc().add(const Duration(hours: 7));
    final firstDate = DateTime(
      jakartaNow.year,
      jakartaNow.month,
      jakartaNow.day,
    );
    final parsed = DateTime.tryParse(controller.text);
    final parsedDate = parsed == null
        ? firstDate
        : DateTime(parsed.year, parsed.month, parsed.day);
    final initialDate = parsedDate.isBefore(firstDate) ? firstDate : parsedDate;
    final date = await showDatePicker(
      context: context,
      initialDate: initialDate,
      firstDate: firstDate,
      lastDate: DateTime(2100),
    );
    if (date == null || !context.mounted) {
      return;
    }

    final time = await showTimePicker(
      context: context,
      initialTime: parsed == null
          ? TimeOfDay.now()
          : TimeOfDay(hour: parsed.hour, minute: parsed.minute),
    );
    if (time == null) {
      return;
    }

    String twoDigits(int number) => number.toString().padLeft(2, '0');
    controller.text =
        '${date.year}-${twoDigits(date.month)}-${twoDigits(date.day)}'
        'T${twoDigits(time.hour)}:${twoDigits(time.minute)}';
  }

  @override
  Widget build(BuildContext context) {
    return TextFormField(
      controller: controller,
      readOnly: true,
      enabled: enabled,
      onTap: enabled ? () => _selectDateTime(context) : null,
      validator: validator,
      decoration: InputDecoration(
        labelText: label,
        helperText: helperText,
        prefixIcon: const Icon(Icons.calendar_month_outlined),
        suffixIcon: const Icon(Icons.schedule_outlined),
      ),
    );
  }
}

class WasteraConfirmationDialog {
  static Future<bool> show({
    required BuildContext context,
    required String title,
    required String message,
    required String confirmLabel,
    bool isDestructive = false,
  }) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(title),
        content: Text(message),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Batal'),
          ),
          if (isDestructive)
            FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: WasteraColors.danger,
                foregroundColor: Colors.white,
              ),
              onPressed: () => Navigator.pop(context, true),
              child: Text(confirmLabel),
            )
          else
            FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: Text(confirmLabel),
            ),
        ],
      ),
    );
    return confirmed ?? false;
  }
}

Future<T?> showWasteraBottomSheet<T>({
  required BuildContext context,
  required WidgetBuilder builder,
  bool isScrollControlled = true,
}) {
  return showModalBottomSheet<T>(
    context: context,
    isScrollControlled: isScrollControlled,
    useSafeArea: true,
    builder: builder,
  );
}

void showWasteraSnackbar(
  BuildContext context, {
  required String message,
  bool isError = false,
}) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(
      SnackBar(
        content: Text(message),
        backgroundColor: isError
            ? WasteraColors.dangerDeep
            : WasteraColors.primaryDark,
      ),
    );
}

(String, Color, Color) _statusStyle(String status) {
  return switch (status) {
    'approved' || 'completed' => (
      _statusLabel(status),
      WasteraColors.success,
      WasteraColors.successSurface,
    ),
    'scheduled' || 'in_transit' => (
      _statusLabel(status),
      WasteraColors.info,
      WasteraColors.infoSurface,
    ),
    'revision_required' || 'cancelled' || 'rejected' => (
      _statusLabel(status),
      WasteraColors.dangerDeep,
      WasteraColors.dangerSurface,
    ),
    'awaiting_approval' || 'awaiting_administration' => (
      _statusLabel(status),
      WasteraColors.warning,
      WasteraColors.warningSurface,
    ),
    _ => (
      _statusLabel(status),
      WasteraColors.processing,
      WasteraColors.processingSurface,
    ),
  };
}

String _statusLabel(String status) {
  return switch (status) {
    'scheduled' => 'Terjadwal',
    'in_transit' => 'Dalam perjalanan',
    'awaiting_weighing' => 'Menunggu Tara',
    'awaiting_loading' => 'Menunggu pemuatan',
    'awaiting_gross_weighing' => 'Menunggu Bruto',
    'awaiting_administration' => 'Menunggu administrasi',
    'awaiting_approval' => 'Menunggu persetujuan',
    'revision_required' => 'Memerlukan revisi',
    'approved' => 'Disetujui',
    'completed' => 'Selesai',
    'rejected' => 'Ditolak',
    'cancelled' => 'Dibatalkan',
    _ => status,
  };
}
