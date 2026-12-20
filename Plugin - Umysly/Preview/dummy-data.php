<?php

/**
 * Dummy data for the local statistics preview: about five years of Masses and general intentions.
 * The numbers are random but repeatable; nothing here comes from the production database.
 */

/**
 * @param DateTimeImmutable $today
 * @return array{days:array<string,array>,general:array<int,array<string,mixed>>}
 */
function umysly_preview_data(DateTimeImmutable $today)
{
    mt_srand(20261220);

    $pick = static function (array $weights) {
        $total = array_sum($weights);
        $roll = mt_rand(1, $total);
        foreach ($weights as $value => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $value;
            }
        }

        return array_key_last($weights);
    };

    // Fixed feasts: 'm-d' => type, name.
    $feasts = array(
        '01-01' => array('slávnosť', 'Panny Márie, Bohorodičky'),
        '01-06' => array('slávnosť', 'Zjavenie Pána'),
        '02-02' => array('sviatok', 'Obetovanie Pána'),
        '03-19' => array('slávnosť', 'Svätého Jozefa'),
        '04-23' => array('spomienka', 'Svätého Vojtecha'),
        '05-01' => array('spomienka', 'Svätého Jozefa Robotníka'),
        '06-29' => array('slávnosť', 'Svätých Petra a Pavla'),
        '07-05' => array('slávnosť', 'Svätých Cyrila a Metoda'),
        '08-15' => array('slávnosť', 'Nanebovzatie Panny Márie'),
        '09-15' => array('slávnosť', 'Sedembolestnej Panny Márie'),
        '10-07' => array('spomienka', 'Panny Márie Ružencovej'),
        '11-01' => array('slávnosť', 'Všetkých svätých'),
        '11-02' => array('spomienka', 'Spomienka na všetkých verných zosnulých'),
        '11-11' => array('spomienka', 'Svätého Martina'),
        '12-08' => array('slávnosť', 'Nepoškvrnené počatie Panny Márie'),
        '12-25' => array('slávnosť', 'Narodenie Pána'),
        '12-26' => array('sviatok', 'Svätého Štefana'),
    );
    $surnames = array('Nováka', 'Hrnčiara', 'Kováča', 'Horváthovej', 'Mrázika', 'Poláka', 'Sedláka', 'Urbana');
    $names = array('Jozefa', 'Máriu', 'Annu', 'Štefana', 'Margitu', 'Pavla', 'Elenu', 'Jána');

    $days = array();
    $date = new DateTimeImmutable('2021-03-01');
    $last = $today->modify('+35 days');
    $today_key = $today->format('Y-m-d');

    while ($date <= $last) {
        $key = $date->format('Y-m-d');
        $weekday = (int) $date->format('N');
        $year = (int) $date->format('Y');
        $feast = $feasts[$date->format('m-d')] ?? array('', '');

        if (7 === $weekday) {
            $times = array('07:30', '09:00', '10:30', '18:00');
        } elseif (6 === $weekday) {
            $times = array('18:00');
        } elseif (in_array($weekday, array(2, 4), true)) {
            $times = array('07:00', '17:30');
        } else {
            $times = array('17:30');
        }
        if ('' !== $feast[0] && 7 !== $weekday) {
            $times = array('09:00', '17:30');
        }

        $masses = array();
        foreach ($times as $time) {
            $past = $key <= $today_key;
            $intention = ($past || $date <= $today->modify('+28 days'))
                ? 'Za + ' . $names[mt_rand(0, 7)] . ' ' . $surnames[mt_rand(0, 7)]
                : '';

            $donation = null;
            if ($past && '' !== $intention) {
                $unknown_rate = 2021 === $year ? 22 : (2022 === $year ? 11 : 4);
                if (mt_rand(1, 100) > $unknown_rate) {
                    $generous = 7 === $weekday || '' !== $feast[0];
                    $weights = $generous
                        ? array(10 => 18, 15 => 8, 20 => 34, 30 => 10, 50 => 24, 100 => 3, 0 => 1)
                        : array(5 => 14, 10 => 38, 15 => 8, 20 => 24, 30 => 6, 50 => 8, 0 => 2);
                    $donation = number_format($pick($weights), 2, '.', '');
                }
            }
            $masses[] = array('time' => $time, 'intention' => $intention, 'donation' => $donation, 'priest' => '', 'note' => '');
        }

        $days[$key] = array('date' => $key, 'type' => $feast[0], 'name' => $feast[1], 'masses' => $masses);
        $date = $date->modify('+1 day');
    }

    // General intentions: received all the time, served after a few weeks.
    $general = array();
    $id = 1;
    $cursor = new DateTimeImmutable('2021-03-01');
    while ($cursor <= $today) {
        if (mt_rand(1, 100) <= 28) {
            $received = $cursor->format('Y-m-d');
            $wait = mt_rand(3, 25) + (mt_rand(1, 100) <= 30 ? mt_rand(30, 110) : mt_rand(0, 25));
            $served = $cursor->modify('+' . $wait . ' days');
            $donation = mt_rand(1, 100) <= 8 ? null : number_format($pick(array(10 => 30, 20 => 34, 30 => 10, 50 => 20, 5 => 6)), 2, '.', '');
            $general[] = array(
                'id' => $id++,
                'intention' => 'Za farnosť a rodiny ' . $id,
                'donation' => $donation,
                'note' => '',
                'received_date' => $received,
                'served_date' => $served <= $today ? $served->format('Y-m-d') : null,
                'served_by' => $served <= $today ? 'P. Jozef' : '',
            );
        }
        $cursor = $cursor->modify('+1 day');
    }

    return array('days' => $days, 'general' => $general);
}
