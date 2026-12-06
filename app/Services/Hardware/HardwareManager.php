<?php

namespace App\Services\Hardware;

use App\Models\HardwareDevice;
use App\Services\Hardware\Adapters\Rfid\SimulationAdapter;
use App\Services\Hardware\Contracts\DeviceInterface;
use App\Services\Hardware\Contracts\RfidEncoderInterface;
use App\Services\Hardware\Contracts\RfidLockInterface;
use App\Services\Hardware\Exceptions\HardwareException;
use Illuminate\Contracts\Container\Container;

/**
 * Titik masuk tunggal untuk semua operasi perangkat. Manager memilih adapter
 * berdasarkan vendor perangkat dan menjaga satu aturan keselamatan:
 * adapter simulasi tidak boleh dijalankan pada perangkat berstatus live,
 * dan sebaliknya perangkat simulasi tidak boleh memakai adapter vendor.
 */
class HardwareManager
{
    public function __construct(private readonly Container $container)
    {
    }

    public function adapterFor(HardwareDevice $device): object
    {
        $key = $device->vendor?->adapter_key ?? 'simulation';
        $class = config("hardware.adapters.$key");

        if ($class === null) {
            throw new HardwareException("Adapter '$key' tidak terdaftar di konfigurasi.");
        }

        $adapter = $this->container->make($class);

        $isSimulationAdapter = $adapter instanceof SimulationAdapter;

        if ($isSimulationAdapter !== $device->isSimulation()) {
            throw new HardwareException(
                'Ketidakcocokan mode: perangkat "'.$device->name.'" berstatus '
                .($device->isSimulation() ? 'simulasi' : 'live').' tetapi adapter yang dipilih tidak sesuai.'
            );
        }

        return $adapter;
    }

    public function deviceInterface(HardwareDevice $device): DeviceInterface
    {
        return $this->expect($this->adapterFor($device), DeviceInterface::class, $device);
    }

    public function encoder(HardwareDevice $device): RfidEncoderInterface
    {
        return $this->expect($this->adapterFor($device), RfidEncoderInterface::class, $device);
    }

    public function lock(HardwareDevice $device): RfidLockInterface
    {
        return $this->expect($this->adapterFor($device), RfidLockInterface::class, $device);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $contract
     * @return T
     */
    private function expect(object $adapter, string $contract, HardwareDevice $device): object
    {
        if (! $adapter instanceof $contract) {
            throw new HardwareException(
                'Adapter untuk perangkat "'.$device->name.'" tidak mendukung fungsi ini.'
            );
        }

        return $adapter;
    }
}
