<?php

namespace App\Crs\Filament\Widgets;

use Filament\Widgets\ChartWidget;

class projectCapacityWidget extends ChartWidget
{
    protected ?string $heading = 'Chart';

    protected function getData(): array
    {
        return [
            'datasets' => [
                [
                    'data' => [
                        1,
                        10,
                        5,
                        14,
                        16,
                        22,
                        43,
                    ],
                ],
            ],
            'labels' => [
                'aaa',
                'bbb',
                'ccc',
                'ssss',
                'ddd',
                'fff',
                'fff',
            ],

            //     'datasets' => [
            //         [
            //             'data' => [
            //                 1,
            //                 10,
            //                 5,
            //                 14,
            //                 16,
            //                 22,
            //                 43
            //             ],
            //         ],
            //     ],
            //     'labels' => [
            //         'aaa',
            //         'bbb',
            //         'ccc',
            //         'ssss',
            //         'ddd',
            //         'fff',
            //         'fff',
            //     ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
