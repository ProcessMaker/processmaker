<?php

namespace ProcessMaker\ImportExport;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use ProcessMaker\Exception\ImportPasswordException;
use ProcessMaker\Models\Script;

class Importer
{
    public $options;

    public $payload;

    public $manifest;

    public $newScriptId;

    public $logger;

    public function __construct(array $payload, Options $options, $logger = null)
    {
        $this->payload = $payload;
        $this->options = $options;
        $this->logger = $logger ?? new Logger();
        $this->manifest = $this->loadManifest();
    }

    public function previewImport()
    {
        return $this->manifest->toArray(true);
    }

    public function loadManifest()
    {
        return Manifest::fromArray($this->payload['export'], $this->options, $this->logger, $this->payload['root']);
    }

    public function doImport($existingAssetInDatabase = null, $importingFromTemplate = false)
    {
        if (Session::has('_alert.serviceTasksNames')) {
            Session::forget('_alert');
        }

        $this->logger->log('Starting Transaction');
        DB::transaction(function () use ($existingAssetInDatabase, $importingFromTemplate): void {
            // First, we save the model so we have IDs set for all assets
            Schema::disableForeignKeyConstraints();
            $this->saveAssets();
            Schema::enableForeignKeyConstraints();

            // Now, run the import method in each Exporter class
            foreach ($this->manifest->all() as $uuid => $exporter) {
                $this->logger->setStatus('associating', $uuid);
                if ($exporter->mode !== 'discard') {
                    $this->logger->log('Associating ' . get_class($exporter->model));
                    $exporter->runImport($existingAssetInDatabase, $importingFromTemplate);
                }
            }

            $this->manifest->runAfterImport();
        });

        $manifest = $this->manifest->all();
        $newProcessId = $manifest[$this->payload['root']]->log['newId'];

        $this->logger->log('Done Importing', ['processId' => $newProcessId, 'message' => self::getMessages()]);

        return $manifest;
    }

    private function saveAssets(): void
    {
        $count = count(Arr::where($this->manifest->all(), fn ($exporter) => $exporter->mode !== 'discard'));
        $this->logger->log("Importing {$count} assets");
        foreach ($this->manifest->all() as $uuid => $exporter) {
            $this->logger->setStatus('saving', $uuid);
            \Log::info('Importing ' . get_class($exporter->model), ['mode' => $exporter->mode]);
            if ($exporter->mode !== 'discard') {
                $this->logger->log('Importing ' . get_class($exporter->model));
                if ($exporter->disableEventsWhenImporting) {
                    $exporter->model->saveQuietly();
                } else {
                    // Set script_id to null before saving data source scripts to prevent conflicts during postImport process.
                    if (get_class($exporter->model) === 'ProcessMaker\Packages\Connectors\DataSources\Models\Script') {
                        $exporter->model->script_id = null;
                    }
                    $exporter->model->save();
                }
                $exporter->log('newId', $exporter->model->id);
            }
        }
    }

    public static function getMessages()
    {
        $message = null;
        if (Session::get('_alert')) {
            $message = Session::get('_alert');
        }

        return $message;
    }

    public static function handlePasswordDecrypt(array $payload, string|null $password)
    {
        if (isset($payload['encrypted']) && $payload['encrypted']) {
            if (!$password) {
                throw new ImportPasswordException('password required');
            }

            $payload = (new ExportEncrypted($password))->decrypt($payload);

            if ($payload['export'] === null) {
                throw new ImportPasswordException('incorrect password');
            }
        }

        return $payload;
    }

    public static function cleanOldFiles()
    {
        collect(Storage::listContents('import', true))->each(function ($file): void {
            if ($file['type'] == 'file' && $file['timestamp'] < now()->subDays(15)->getTimestamp()) {
                Storage::disk('public')->delete($file['path']);
            }
        });
    }
}
