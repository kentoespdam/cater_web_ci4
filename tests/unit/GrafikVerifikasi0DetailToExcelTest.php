<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\GrafikVerifikasi0DetailToExcel;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\Test\CIUnitTestCase;
use OpenSpout\Reader\XLSX\Reader;
use ZipArchive;

/**
 * @internal
 */
final class GrafikVerifikasi0DetailToExcelTest extends CIUnitTestCase
{
    public function testGeneratesValidXlsxWithGroupedHeadersStylesAndCumulativeTotals(): void
    {
        $branches = [
            [
                'id' => '01',
                'nama' => 'Cabang Kota',
                'target_awal_bulan' => [10, 12, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
                'target_bulan_ini' => [10, 9, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
                'aktivitas_verifikasi_mentah' => [3, 4, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
            ],
        ];

        $library = new GrafikVerifikasi0DetailToExcel(2026, $branches);
        $response = $library->download();

        $this->assertInstanceOf(DownloadResponse::class, $response);

        ob_start();
        $response->send();
        $content = ob_get_clean();
        $this->assertNotEmpty($content);

        $tempFile = tempnam(sys_get_temp_dir(), 'test_grafik_verif0_xlsx_');
        $this->assertNotFalse($tempFile);
        file_put_contents($tempFile, $content);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tempFile) === true);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $stylesXml = $zip->getFromName('xl/styles.xml');
        $zip->close();

        $this->assertIsString($sheetXml);
        $this->assertIsString($stylesXml);
        $this->assertStringContainsString('<mergeCell ref="A1:A2"/>', $sheetXml);
        $this->assertStringContainsString('<mergeCell ref="B1:B2"/>', $sheetXml);
        $this->assertStringContainsString('<mergeCell ref="C1:F1"/>', $sheetXml);
        $this->assertStringContainsString('width="10"', $sheetXml);
        $this->assertStringContainsString('width="16"', $sheetXml);
        $this->assertStringContainsString('width="22"', $sheetXml);
        $this->assertStringContainsString('ht="26"', $sheetXml);
        $this->assertStringContainsString('ht="38"', $sheetXml);
        $this->assertStringContainsString('ht="20"', $sheetXml);
        $this->assertStringContainsString('ht="24"', $sheetXml);

        $this->assertStringContainsString('1E3A5F', $stylesXml);
        $this->assertStringContainsString('EFF6FF', $stylesXml);
        $this->assertStringContainsString('F8FAFC', $stylesXml);
        $this->assertStringContainsString('E2E8F0', $stylesXml);
        $this->assertStringContainsString('CBD5E1', $stylesXml);
        $this->assertStringContainsString('94A3B8', $stylesXml);
        $this->assertStringContainsString('1E293B', $stylesXml);
        $this->assertStringContainsString('numFmtId="3"', $stylesXml);
        $this->assertStringContainsString('wrapText="1"', $stylesXml);

        $reader = new Reader();
        $reader->open($tempFile);
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();
        @unlink($tempFile);

        $this->assertCount(15, $rows);
        $this->assertSame(['Tahun', 'Bulan', 'Cabang Kota', '', '', ''], $rows[0]);
        $this->assertSame([
            '',
            '',
            'Target bruto',
            'Target tersisa (Nomor Sambung cocok s.d. bulan lalu)',
            'Verifikasi bulan ini (semua aktivitas)',
            'Akumulasi verifikasi (semua aktivitas)',
        ], $rows[1]);
        $this->assertSame(['2026', 'Januari', 10, 10, 3, 3], $rows[2]);
        $this->assertSame(['2026', 'Februari', 12, 9, 4, 7], $rows[3]);
        // Cumulative 3 + 7 + (7 * 10 months) = 80 matches JS tfoot sum of monthly akumulasi_mentah
        $this->assertSame(['Total', '12 bulan', 22, 19, 7, 80], $rows[14]);
    }
}
