<?php

declare(strict_types=1);

namespace App\Controllers\Cetak;

use App\Controllers\BaseController;
use App\Libraries\GrafikVerifikasi0DetailToExcel;
use App\Services\Verif0MeterReconciliationService;
use CodeIgniter\HTTP\ResponseInterface;

final class GrafikVerifikasi0Detail extends BaseController
{
    public function __construct(
        private readonly ?Verif0MeterReconciliationService $service = null,
    ) {
    }

    public function index(): ResponseInterface
    {
        $rawTahun = $this->request->getGet('tahun');
        $tahun = ($rawTahun === null || $rawTahun === '')
            ? (int) date('Y')
            : filter_var($rawTahun, FILTER_VALIDATE_INT);

        if ($tahun === false || $tahun < 2000 || $tahun > 2100) {
            return $this->response->setStatusCode(400)->setBody('Tahun tidak valid.');
        }

        $cabang = trim((string) ($this->request->getGet('cabang') ?? ''));

        $service = $this->service ?? new Verif0MeterReconciliationService();
        $snapshotPath = $service->getSnapshotPath((int) $tahun);

        if (! is_file($snapshotPath)) {
            return $this->response->setStatusCode(404)->setBody("Snapshot verifikasi 0 meter untuk tahun {$tahun} belum tersedia.");
        }

        $jsonContent = file_get_contents($snapshotPath);

        if ($jsonContent === false) {
            return $this->response->setStatusCode(500)->setBody('Gagal membaca file snapshot.');
        }

        $payload = json_decode($jsonContent, true);

        if (! is_array($payload) || ! is_array($payload['cabang'] ?? null)) {
            return $this->response->setStatusCode(500)->setBody('Format snapshot tidak valid.');
        }

        $branches = $payload['cabang'];

        if ($cabang !== '') {
            $branches = array_values(array_filter(
                $branches,
                static fn (mixed $branch): bool => is_array($branch) && stripos((string) ($branch['nama'] ?? ''), $cabang) !== false,
            ));
        }

        return (new GrafikVerifikasi0DetailToExcel((int) $tahun, $branches, $cabang))->download();
    }
}
