<?php

namespace App\Services;

/** Temporary file sa disk na kusang nabubura kapag isinara ang handle. */
class ReportCsvFile
{
    private mixed $handle;

    public function __construct()
    {
        $this->handle = @tmpfile();
        if ($this->handle === false) {
            throw new ReportExportException('Unable to create the private CSV staging file. No download was created.');
        }
    }

    /** File handle ng temporary file. */
    public function handle(): mixed
    {
        return $this->handle;
    }

    /** Isinasara at binubura ang file. */
    public function close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
    }

    /** Siguradong isinasara ang file. */
    public function __destruct()
    {
        $this->close();
    }
}
