<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\DownloadResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderStyle;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

final class GrafikVerifikasi0DetailToExcel
{
    private const MONTH_NAMES = [
        'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember',
    ];

    private const METRIC_LABELS = [
        'Target bruto',
        'Target tersisa (Nomor Sambung cocok s.d. bulan lalu)',
        'Verifikasi bulan ini (semua aktivitas)',
        'Akumulasi verifikasi (semua aktivitas)',
    ];

    /**
     * @param list<array<string, mixed>> $branches
     */
    public function __construct(
        private readonly int $tahun,
        private readonly array $branches,
        private readonly string $cabangFilter = '',
    ) {
    }

    public function download(): DownloadResponse
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'grafik_verif0_detail_');

        if ($tempFile === false) {
            throw new \RuntimeException('Failed to create temporary file.');
        }

        register_shutdown_function(static function () use ($tempFile): void {
            if (file_exists($tempFile)) {
                @unlink($tempFile);
            }
        });

        $branches = array_values($this->branches);
        $branchCount = count($branches);

        $options = new Options();
        $options->mergeCells(0, 1, 0, 2);
        $options->mergeCells(1, 1, 1, 2);
        $options->setColumnWidth(10.0, 1);
        $options->setColumnWidth(16.0, 2);

        if ($branchCount > 0) {
            $options->setColumnWidthForRange(22.0, 3, 2 + ($branchCount * 4));
        }

        foreach ($branches as $index => $branch) {
            $startCol = 2 + ($index * 4);
            $options->mergeCells($startCol, 1, $startCol + 3, 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($tempFile);

        $headerBorder = $this->makeBorder('94A3B8', BorderWidth::THIN);
        $bodyBorder = $this->makeBorder('CBD5E1', BorderWidth::THIN);
        $totalBorder = $this->makeBorder(
            '94A3B8',
            BorderWidth::THIN,
            new BorderPart(BorderName::TOP, '1E293B', BorderWidth::MEDIUM, BorderStyle::SOLID),
        );

        $groupHeaderStyle = (new Style())
            ->withFontBold(true)
            ->withFontColor(Color::WHITE)
            ->withBackgroundColor('1E3A5F')
            ->withCellAlignment(CellAlignment::CENTER)
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->withBorder($headerBorder);

        $subHeaderStyle = (new Style())
            ->withFontBold(true)
            ->withFontColor('0F172A')
            ->withBackgroundColor('EFF6FF')
            ->withCellAlignment(CellAlignment::CENTER)
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->withShouldWrapText(true)
            ->withBorder($headerBorder);

        $headerRow1 = ['Tahun', 'Bulan'];
        $headerRow2 = ['', ''];
        $subHeaderStyles = [$groupHeaderStyle, $groupHeaderStyle];

        foreach ($branches as $branch) {
            $branchName = (string) ($branch['nama'] ?? '');
            $headerRow1[] = $branchName;
            $headerRow1[] = '';
            $headerRow1[] = '';
            $headerRow1[] = '';

            foreach (self::METRIC_LABELS as $label) {
                $headerRow2[] = $label;
                $subHeaderStyles[] = $subHeaderStyle;
            }
        }

        $writer->addRow(Row::fromValuesWithStyle($headerRow1, $groupHeaderStyle, 26.0));
        $writer->addRow(Row::fromValuesWithStyles($headerRow2, $subHeaderStyles, 38.0));

        $bodyStylesByParity = [
            0 => $this->makeBodyRowStyles($branchCount, Color::WHITE, $bodyBorder),
            1 => $this->makeBodyRowStyles($branchCount, 'F8FAFC', $bodyBorder),
        ];

        $runningCumulative = array_fill(0, $branchCount, 0);
        $sums = array_fill(0, $branchCount * 4, 0);

        for ($month = 0; $month < 12; $month++) {
            $rowValues = [(string) $this->tahun, self::MONTH_NAMES[$month]];

            foreach ($branches as $branchIndex => $branch) {
                $targetBruto = (int) ($branch['target_awal_bulan'][$month] ?? 0);
                $targetTersisa = (int) ($branch['target_bulan_ini'][$month] ?? 0);
                $verifBulanIni = (int) ($branch['aktivitas_verifikasi_mentah'][$month] ?? 0);
                $runningCumulative[$branchIndex] += $verifBulanIni;
                $akumulasi = $runningCumulative[$branchIndex];

                $metrics = [$targetBruto, $targetTersisa, $verifBulanIni, $akumulasi];
                $offset = $branchIndex * 4;

                foreach ($metrics as $metricIndex => $value) {
                    $rowValues[] = $value;
                    $sums[$offset + $metricIndex] += $value;
                }
            }

            $writer->addRow(Row::fromValuesWithStyles($rowValues, $bodyStylesByParity[$month % 2], 20.0));
        }

        $totalStyles = $this->makeTotalRowStyles($branchCount, $totalBorder);
        $totalRow = array_merge(['Total', '12 bulan'], $sums);
        $writer->addRow(Row::fromValuesWithStyles($totalRow, $totalStyles, 24.0));

        $writer->close();

        return response()->download($tempFile, null)
            ->setFileName("grafik_verifikasi_0_detail_{$this->tahun}.xlsx")
            ->setContentType('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    private function makeBorder(string $color, BorderWidth $width, ?BorderPart $topOverride = null): Border
    {
        return new Border(
            $topOverride ?? new BorderPart(BorderName::TOP, $color, $width, BorderStyle::SOLID),
            new BorderPart(BorderName::RIGHT, $color, $width, BorderStyle::SOLID),
            new BorderPart(BorderName::BOTTOM, $color, $width, BorderStyle::SOLID),
            new BorderPart(BorderName::LEFT, $color, $width, BorderStyle::SOLID),
        );
    }

    /**
     * @return list<Style>
     */
    private function makeBodyRowStyles(int $branchCount, string $backgroundColor, Border $border): array
    {
        $base = (new Style())
            ->withFontColor('0F172A')
            ->withBackgroundColor($backgroundColor)
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->withBorder($border);

        $yearStyle = $base->withCellAlignment(CellAlignment::CENTER);
        $monthStyle = $base->withCellAlignment(CellAlignment::LEFT);
        $numberStyle = $base->withCellAlignment(CellAlignment::RIGHT)->withFormat('#,##0');

        return array_merge(
            [$yearStyle, $monthStyle],
            array_fill(0, $branchCount * 4, $numberStyle),
        );
    }

    /**
     * @return list<Style>
     */
    private function makeTotalRowStyles(int $branchCount, Border $border): array
    {
        $base = (new Style())
            ->withFontBold(true)
            ->withFontColor('0F172A')
            ->withBackgroundColor('E2E8F0')
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->withBorder($border);

        $labelCenter = $base->withCellAlignment(CellAlignment::CENTER);
        $labelLeft = $base->withCellAlignment(CellAlignment::LEFT);
        $numberStyle = $base->withCellAlignment(CellAlignment::RIGHT)->withFormat('#,##0');

        return array_merge(
            [$labelCenter, $labelLeft],
            array_fill(0, $branchCount * 4, $numberStyle),
        );
    }
}
