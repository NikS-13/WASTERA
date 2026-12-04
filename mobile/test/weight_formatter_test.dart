import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/utils/weight_formatter.dart';

void main() {
  test('formats API kilogram values without changing their magnitude', () {
    expect(formatWeight('1000.000'), '1.000');
    expect(formatWeight('5000.000'), '5.000');
    expect(formatWeight('4000.000'), '4.000');
    expect(formatWeight('1000.125'), '1.000,125');
  });
}
