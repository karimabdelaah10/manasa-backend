<?php

namespace App\Actions\Registration;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\RegistrationRequest;
use App\Models\User;
use App\Support\Codes;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** A pending teacher account, its request, and the uploaded recitation / ijazah (on the private disk). */
class SubmitTeacherApplication
{
    public function __construct(private EnsurePhoneIsFree $ensurePhoneIsFree) {}

    /** @param array{recitation: UploadedFile, ijazah_file?: ?UploadedFile} $files */
    public function __invoke(array $data, array $files): RegistrationRequest
    {
        $phone = Phone::normalize($data['phone'], $data['country_code']);
        ($this->ensurePhoneIsFree)($phone, 'phone', $data['country_code']);

        $stored = [];
        try {
            return DB::transaction(function () use ($data, $files, $phone, &$stored) {
                $teacher = User::create([
                    'name' => $data['name'],
                    'phone' => $phone,
                    'country_code' => $data['country_code'],
                    'whatsapp' => Phone::normalize($data['whatsapp'] ?? '', $data['country_code']) ?: null,
                    'country_id' => $data['country_id'] ?? null,
                    'email' => $data['email'] ?? null,
                    'gender' => $data['gender'],
                    'password' => $data['password'],
                    'status' => UserStatus::Pending,
                ]);
                $teacher->assignRole(Role::Teacher->value);

                $request = RegistrationRequest::create([
                    'reference' => Codes::reference(RequestType::Teacher),
                    'type' => RequestType::Teacher,
                    'user_id' => $teacher->id,
                    'status' => RequestStatus::Pending,
                    'payload' => Arr::except($data, ['password', 'password_confirmation', 'recitation', 'ijazah_file', 'agree']),
                ]);

                foreach (['recitation' => 'recitation', 'ijazah' => 'ijazah_file'] as $kind => $key) {
                    $file = $files[$key] ?? null;
                    if (! $file instanceof UploadedFile) {
                        continue;
                    }
                    $path = $file->store("applications/{$request->reference}", 'local');
                    $stored[] = $path;
                    $request->files()->create([
                        'kind' => $kind,
                        'disk' => 'local',
                        'path' => $path,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
                        'mime' => $file->getMimeType(),
                        'size' => $file->getSize(),
                    ]);
                }

                return $request;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored); // don't keep files for a request that wasn't saved
            throw $e;
        }
    }
}
