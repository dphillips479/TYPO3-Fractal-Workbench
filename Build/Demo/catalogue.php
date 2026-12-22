<?php

declare(strict_types=1);

// Scenario ID => [Fluid arguments, reading guide].
return [
    'sequencer' => [
        'Sequencer', 'Setze einzelne Töne oder baue aus mehreren Reihen einen Akkord.',
        ['active' => 'Ton → Schritt → 1. Fehlende Einträge bleiben stumm.'],
        'Lies jede Spalte von unten nach oben. Ein Punkt kennzeichnet aktive Töne zusätzlich zur Farbe.',
        'Die Pfeiltasten bewegen den Fokus, die Leertaste schaltet einen Ton. Das Raster ist ein einzelner Tabstopp.',
        [
            'melodie' => [['active' => ['C4' => [1 => 1], 'E4' => [2 => 1], 'G4' => [3 => 1, 5 => 1], 'A4' => [4 => 1], 'D4' => [7 => 1]]],
                'Morgenrot steigt in vier Schritten bis zum A4. Spalten sechs und acht lassen Platz zum Atmen.'],
            'akkorde' => [['active' => ['C4' => [1 => 1, 5 => 1], 'E4' => [1 => 1, 5 => 1], 'G4' => [1 => 1, 3 => 1], 'A4' => [5 => 1, 7 => 1]]],
                'Drei Punkte übereinander ergeben einen Dreiklang. Vergleiche die oberen Töne in Spalte eins und fünf.'],
            'leer' => [[], 'Nach dem Leeren bleibt das Raster fokussierbar. Der erste gesetzte Ton macht Start wieder verfügbar.'],
        ],
    ],
    'preset' => [
        'Klangvorlage', 'Eine Karte lädt ein komplettes Muster. Die Lautstärke bleibt beim Wechsel erhalten.',
        ['title' => 'Kurzer Name', 'description' => 'Höreindruck in einem Satz', 'bpm' => '60 bis 160 Schläge pro Minute',
         'wave' => 'Sinus, Dreieck oder Sägezahn', 'pattern' => 'Acht Noten oder Pausen, getrennt durch Leerzeichen'],
        'Cover, Titel und Tempo bilden eine einzige Schaltfläche. Die Kennwerte stehen unter der Beschreibung.',
        'Enter lädt das Muster und setzt den Fokus auf Start. Zurück stellt das vorherige Muster wieder her.',
        [
            'morgenrot' => [[], 'Die Standardwerte im Template erzeugen den ruhigen Sinusklang mit 92 BPM.'],
            'nachtzug' => [['title' => 'Nachtzug', 'description' => 'Ein kurzer Puls, dann setzt der Zug sich in Bewegung.',
                'wave' => 'Dreieck', 'bpm' => 128, 'pattern' => 'C4 G4 C4 - E4 D4 A4 G4'],
                'Die eckige Illustration greift die Dreieckswelle auf. Der vierte Schritt ist eine Pause.'],
            'langtext' => [['title' => 'Die letzte Bahn zum Meer', 'bpm' => 76,
                'description' => 'Ein leiser Auftakt, eine lange Pause und drei Töne, die wie Lichter am Fenster vorbeiziehen.',
                'pattern' => 'D4 - - - A4 G4 E4 -'],
                'Wechsle zu Mobil. Auch wenn der Text umbricht, bleiben Tempo und Klangfarbe vollständig lesbar.'],
        ],
    ],
    'synth' => [
        'Klangfarbe', 'Vergleiche, wie die Wellenform den Charakter einer Melodie verändert.',
        ['shape' => 'Sinus, Dreieck oder Sägezahn', 'volume' => 'Lautstärke von 0 bis 100 Prozent'],
        'Die helle Kurve zeigt die Grundform. Die dunkle Fläche der Auswahl und der Name darüber markieren dieselbe Einstellung.',
        'Die Pfeiltasten wechseln die Welle. Ein stummer Loop läuft bei 0 Prozent weiter.',
        [
            'sinus' => [['shape' => 'Sinus', 'volume' => 35], 'Rund und weich. Beginne mit einem Sinus, um die Tonfolge ohne scharfe Obertöne zu hören.'],
            'dreieck' => [['shape' => 'Dreieck', 'volume' => 55], 'Gerade Flanken und spitze Übergänge. Diese Wellenform gibt Nachtzug seinen helleren Puls.'],
            'saegezahn' => [['shape' => 'Sägezahn', 'volume' => 0], 'Die Kurve springt nach jeder Rampe zurück. Hier steht der Regler auf null, die Klangwahl bleibt sichtbar.'],
        ],
    ],
    'navigation' => [
        'Navigation', 'Verbinde die Abschnitte im Studio mit dem Fractal Styleguide.',
        ['active' => 'Aktueller Abschnitt im Studio'],
        'Der aktive Abschnitt ist fett gesetzt. Die orange Linie zeichnet den Wechsel in den Styleguide aus.',
        'Der Sprunglink ist beim ersten Tab sichtbar. Mit Enter öffnet sich das Ziel.',
        [
            'studio' => [['active' => 'studio'], 'Das Instrument ist der erste Abschnitt. Auf kleinen Bildschirmen stehen die Links unter der Wortmarke.'],
            'vorlagen' => [['active' => 'vorlagen'], 'Die Hervorhebung folgt dem Abschnitt mit den beiden Klangkarten.'],
        ],
    ],
    'studio' => [
        'Studio', 'Die komplette Komposition verbindet Navigation, Instrument und Klangkarten.',
        [], 'Auf breiten Flächen stehen Raster und Klangfarbe nebeneinander. Mobil folgt die Klangfarbe dem Raster.',
        'Im Studio startet die Wiedergabe nur auf Wunsch. Escape stoppt sie, ohne Noten zu löschen.',
        ['morgenrot' => [[], 'Die Startansicht verwendet die erste Klangvorlage. Scrolle in der Vorschau bis zu den Karten oder öffne das Studio zum Spielen.']],
    ],
];
