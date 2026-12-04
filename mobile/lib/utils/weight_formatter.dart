String formatWeight(Object? value) {
  if (value == null) {
    return '—';
  }

  final match = RegExp(r'^([+-]?)(\d+)(?:\.(\d{1,3}))?$')
      .firstMatch(value.toString());
  if (match == null) {
    return value.toString();
  }

  final integer =
      (match.group(2)!.replaceFirst(RegExp(r'^0+'), '').isEmpty
              ? '0'
              : match.group(2)!.replaceFirst(RegExp(r'^0+'), ''))
          .replaceAllMapped(RegExp(r'\B(?=(\d{3})+(?!\d))'), (_) => '.');
  final fraction = (match.group(3) ?? '').replaceFirst(RegExp(r'0+$'), '');

  return '${match.group(1) == '-' ? '-' : ''}$integer'
      '${fraction.isEmpty ? '' : ',$fraction'}';
}
