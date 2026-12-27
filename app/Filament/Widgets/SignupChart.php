<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Analytics;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Livewire\Attributes\Locked;

class SignupChart extends ChartWidget
{
    protected string $view = 'filament.widgets.signup-chart';

    protected ?string $heading = 'Cumulative signups among retained accounts';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '16rem';

    /** @var array<string, int> */
    #[Locked]
    public array $series = [];

    public static function canView(): bool
    {
        return Analytics::canAccess();
    }

    public function getDescription(): string
    {
        $total = last($this->series);

        return sprintf(
            'All time · %s to %s · %s %s. Deleted account history is unavailable.',
            array_key_first($this->series),
            array_key_last($this->series),
            number_format($total),
            $total === 1 ? 'signup' : 'signups',
        );
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        return [
            'labels' => array_keys($this->series),
            'datasets' => [[
                'label' => 'Cumulative signups',
                'data' => array_values($this->series),
                'pointRadius' => count($this->series) === 1 ? 4 : 0,
                'pointHoverRadius' => 5,
                'borderWidth' => 2,
                'fill' => true,
                'tension' => 0,
            ]],
        ];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                maintainAspectRatio: false,
                interaction: { mode: 'index', axis: 'x', intersect: false },
                plugins: { legend: { display: false } },
                scales: {
                    x: { ticks: { maxTicksLimit: 8, maxRotation: 0, color: ctx => getComputedStyle(ctx.chart.canvas).color } },
                    y: { beginAtZero: true, ticks: { precision: 0, color: ctx => getComputedStyle(ctx.chart.canvas).color } },
                },
            }
            JS);
    }
}
