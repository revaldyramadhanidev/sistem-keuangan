
<?php

/*
|--------------------------------------------------------------------------
| FORMAT RUPIAH
|--------------------------------------------------------------------------
| Mendukung nominal besar tanpa kehilangan presisi float.
| Contoh:
| 1000000       => Rp 1.000.000
| 10000000000   => Rp 10.000.000.000
| 10000000000.50 => Rp 10.000.000.001
|--------------------------------------------------------------------------
*/

function rupiah($angka)
{
    $angka = trim((string) $angka);

    if ($angka === '' || !preg_match('/^-?\d+(?:\.\d+)?$/', $angka)) {
        return 'Rp 0';
    }

    $negatif = str_starts_with($angka, '-');

    if ($negatif) {
        $angka = substr($angka, 1);
    }

    $bagian = explode('.', $angka, 2);

    $integer = ltrim($bagian[0], '0');
    $integer = $integer === '' ? '0' : $integer;

    $decimal = $bagian[1] ?? '0';

    /*
    |--------------------------------------------------------------------------
    | PEMBULATAN KE RUPIAH UTUH
    |--------------------------------------------------------------------------
    */

    if (isset($decimal[0]) && (int) $decimal[0] >= 5) {

        $digits = str_split($integer);
        $carry = 1;

        for ($i = count($digits) - 1; $i >= 0 && $carry; $i--) {

            $digit = (int) $digits[$i] + $carry;

            if ($digit >= 10) {
                $digits[$i] = '0';
            } else {
                $digits[$i] = (string) $digit;
                $carry = 0;
            }
        }

        if ($carry) {
            array_unshift($digits, '1');
        }

        $integer = implode('', $digits);
    }

    /*
    |--------------------------------------------------------------------------
    | FORMAT PEMISAH RIBUAN
    |--------------------------------------------------------------------------
    */

    $formatted = preg_replace(
        '/\B(?=(\d{3})+(?!\d))/',
        '.',
        $integer
    );

    return 'Rp ' . ($negatif ? '-' : '') . $formatted;
}

?>
