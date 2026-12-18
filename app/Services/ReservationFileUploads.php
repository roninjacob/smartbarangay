<?php

namespace App\Services;

use App\Models\Reservation;
use App\Models\ReservationRequirement;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Validation at pag-save ng in-upload na files (private storage, generated na filenames). */
class ReservationFileUploads
{
    /** Vina-validate ang files (type, laki) para sa bawat requirement. */
    public function validate(Request $request, Collection $requirements): array
    {
        $input = $request->all();
        $rules = ['attachments' => ['nullable', 'array']];
        $labels = [];
        if (is_array($input['attachments'] ?? null)) {
            foreach (array_keys($input['attachments']) as $id) {
                if (! $requirements->contains(fn ($requirement) => (string) $requirement->id === (string) $id)) {
                    throw ValidationException::withMessages(['attachments' => 'Please upload files only for this service’s listed requirements.']);
                }
            }
        }
        foreach ($requirements as $requirement) {
            $key = 'attachments.'.$requirement->id;
            $labels[$key] = $requirement->name.' file';
            $rules[$key] = ['bail', $requirement->is_required ? 'required' : 'nullable', 'file',
                'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png',
                'extensions:pdf,jpg,jpeg,png', 'max:5120',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! $value instanceof UploadedFile || ! $value->isValid()) {
                        return;
                    }
                    $mime = File::mimeType($value->getRealPath());
                    $expected = match (strtolower($value->getClientOriginalExtension())) {
                        'pdf' => 'application/pdf', 'jpg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', default => null,
                    };
                    if ($mime !== $expected || ($mime !== 'application/pdf' && @getimagesize($value->getRealPath()) === false)) {
                        $fail('The file extension must match its actual PDF or image content.');
                    }
                }];
        }
        $validated = Validator::make($input, $rules, [], $labels)->validate();

        return array_filter($validated['attachments'] ?? [], fn ($file) => $file instanceof UploadedFile);
    }

    /**
     * Files para sa requirements na naka-save sa request, naka-key sa id. Puwedeng hindi palitan ang may file na.
     *
     * @param  list<int>  $alreadySent  requirement ids
     */
    public function validateFor(Request $request, Collection $requirements, array $alreadySent): array
    {
        return $this->validate($request, $requirements->map(fn (ReservationRequirement $requirement) => (object) ['id' => $requirement->id, 'name' => $requirement->name,
            'is_required' => $requirement->is_required && ! in_array($requirement->id, $alreadySent, true)]));
    }

    /** Pinapalitan ng resident ang files. Naka-record pa rin ang mga dati, private, at may markang napalitan. */
    public function replace(Reservation $reservation, Collection $requirements, array $files, array &$storedPaths): void
    {
        foreach ($files as $requirementId => $file) {
            $reservation->attachments()->where('reservation_requirement_id', $requirementId)->update(['replaced_at' => now('UTC')]);
            $this->save($reservation, $requirements->firstWhere('id', $requirementId), $file, $storedPaths, $requirementId);
        }
    }

    /** Sine-save ang files sa private storage. */
    public function store(Reservation $reservation, array $files, array &$storedPaths): void
    {
        $snapshots = $reservation->requirementSnapshots()->get()->keyBy('service_requirement_id');
        foreach ($files as $requirementId => $file) {
            $snapshot = $snapshots->get($requirementId);
            if (! $snapshot) {
                throw ValidationException::withMessages(['attachments' => 'The submitted requirement could not be matched to the reservation snapshot.']);
            }
            $this->save($reservation, $snapshot, $file, $storedPaths, $requirementId);
        }
    }

    private function save(Reservation $reservation, ReservationRequirement $snapshot, UploadedFile $file, array &$storedPaths, int $inputId): void
    {
        $path = 'reservation-attachments/'.$reservation->id.'/'.Str::random(40).'.'.$file->extension();
        // Sine-save muna ang path bago magsulat para malinis din kapag kalahati lang ang naisulat.
        $storedPaths[] = $path;
        $saved = Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        if (! $saved) {
            throw ValidationException::withMessages(['attachments.'.$inputId => 'We could not save this file. Please select your files and try again.']);
        }
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?: 'Submitted file';
        $reservation->attachments()->create([
            'service_requirement_id' => $snapshot->service_requirement_id, 'original_filename' => mb_substr($name, 0, 240),
            'reservation_requirement_id' => $snapshot->id,
            'stored_path' => $path, 'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize(),
        ]);
    }

    /** Binubura ang files kapag hindi natuloy ang transaction. */
    public function cleanup(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk('local')->delete($paths);
        }
    }
}
