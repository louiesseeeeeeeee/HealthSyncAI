<?php

namespace App\Services;

use InvalidArgumentException;

class SimpleXlsxZip
{
    /** @var array<string, string> */
    private array $entries = [];

    public static function openEntries(string $path, int $maxEntryBytes = 5_000_000): self
    {
        $data = @file_get_contents($path);
        if ($data === false || strlen($data) < 22) {
            throw new InvalidArgumentException('The XLSX workbook could not be read.');
        }

        $eocdPos = strrpos($data, "\x50\x4b\x05\x06");
        if ($eocdPos === false) {
            throw new InvalidArgumentException('The XLSX workbook is not a valid ZIP archive.');
        }

        $eocd = unpack('Vsignature/vdisk/vcdDisk/vcdRecords/vtotalRecords/VcdSize/VcdOffset/vcommentLen', substr($data, $eocdPos, 22));
        if (! is_array($eocd)) {
            throw new InvalidArgumentException('The XLSX workbook directory is unreadable.');
        }

        $self = new self;
        $offset = (int) $eocd['cdOffset'];
        $count = (int) $eocd['totalRecords'];

        for ($i = 0; $i < $count; $i++) {
            if ($offset + 46 > strlen($data)) {
                break;
            }
            $hdr = unpack(
                'Vsig/vverMade/vverReq/vflags/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdiskStart/vintAttr/VextAttr/VlocalOffset',
                substr($data, $offset, 46)
            );
            if (! is_array($hdr) || $hdr['sig'] !== 0x02014b50) {
                break;
            }

            $nameLen = (int) $hdr['nameLen'];
            $name = substr($data, $offset + 46, $nameLen);
            $offset += 46 + $nameLen + (int) $hdr['extraLen'] + (int) $hdr['commentLen'];

            if (str_ends_with($name, '/')) {
                continue;
            }

            if ((int) $hdr['uncompSize'] > $maxEntryBytes) {
                throw new InvalidArgumentException('The workbook contains an XML file that exceeds the import limit.');
            }

            $localOffset = (int) $hdr['localOffset'];
            if ($localOffset + 30 > strlen($data)) {
                continue;
            }

            $localHdr = unpack('Vsig/vver/vflags/vmethod/vmtime/vmdate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen', substr($data, $localOffset, 30));
            if (! is_array($localHdr) || $localHdr['sig'] !== 0x04034b50) {
                continue;
            }

            $dataStart = $localOffset + 30 + (int) $localHdr['nameLen'] + (int) $localHdr['extraLen'];
            $compSize = (int) $hdr['compSize'];
            $compressed = substr($data, $dataStart, $compSize);
            $method = (int) $hdr['method'];

            if ($method === 0) {
                $content = $compressed;
            } elseif ($method === 8) {
                $content = @gzinflate($compressed);
                if ($content === false) {
                    throw new InvalidArgumentException('The XLSX workbook XML stream could not be decompressed.');
                }
            } else {
                throw new InvalidArgumentException('Unsupported XLSX compression method.');
            }

            if (strlen($content) > $maxEntryBytes) {
                throw new InvalidArgumentException('The workbook contains an XML file that exceeds the import limit.');
            }

            $self->entries[$name] = $content;
        }

        return $self;
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    public function get(string $name): ?string
    {
        return $this->entries[$name] ?? null;
    }
}
