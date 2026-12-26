<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\EmployeeProfile;
use App\Models\SalesCrm\Division;
use App\Models\SalesCrm\Employee;
use App\Models\SalesCrm\User;
use App\Services\Notifications\NotificationService;
use App\Support\EmployeeProfileRules;
use App\Support\UaeMobileNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken as SanctumToken;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    #[OA\Post(
        path: '/api/v1/login',
        summary: 'Employee login with mobile number',
        description: 'Log in with the phone number stored on the employee record. Punctuation is ignored, and common UAE local and international formats are also recognized.',
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['phone', 'password'],
                properties: [
                    new OA\Property(property: 'phone', type: 'string', example: '+971542791582'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', example: 'password123'),
                    new OA\Property(property: 'device_name', type: 'string', example: 'mobile'),
                    new OA\Property(property: 'fcm_token', type: 'string', example: 'fcm-device-token'),
                    new OA\Property(property: 'platform', type: 'string', enum: ['android', 'ios', 'web'], example: 'android'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful login',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'access_token', type: 'string'),
                        new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
                        new OA\Property(
                            property: 'user',
                            properties: [
                                new OA\Property(property: 'id', type: 'integer'),
                                new OA\Property(property: 'name', type: 'string'),
                                new OA\Property(property: 'email', type: 'string'),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function login(LoginRequest $request): JsonResponse
    {
        $employee = $this->employeeForPhone($request->string('phone')->toString());

        /** @var User|null $user */
        $user = $employee?->user;

        if ($employee === null || $user === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'phone' => [__('These credentials do not match our records.')],
            ]);
        }

        if ($employee->status !== 1) {
            throw ValidationException::withMessages([
                'phone' => [__('Your employee account is inactive.')],
            ]);
        }

        $user->setRelation('employee', $employee);

        $deviceName = $request->string('device_name')->toString();
        $deviceName = $deviceName !== '' ? $deviceName : 'mobile';

        $token = $user->createToken($deviceName)->plainTextToken;

        $fcmToken = trim($request->string('fcm_token')->toString());
        if ($fcmToken !== '') {
            $platform = trim($request->string('platform')->toString());
            app(NotificationService::class)->registerDeviceToken(
                user: $user,
                token: $fcmToken,
                platform: $platform !== '' ? $platform : null,
                deviceName: $deviceName,
            );
        }

        $data = clone $user;
        $data->access_token = $token;
        $data->token = $token;
        $data->token_type = 'Bearer';

        $role = null;
        if (method_exists($user, 'roleNames')) {
            $names = $user->roleNames();
            $role = is_array($names) && count($names) ? $names[0] : null;
        }

        $data->user = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $role,
        ];

        return $this->successResponse($data);
    }

    /**
     * Find the single employee matching the supplied phone number.
     * Ambiguous (shared) numbers return null.
     */
    private function employeeForPhone(string $phone): ?Employee
    {
        $phoneDigits = preg_replace('/\D/', '', $phone) ?? '';

        if ($phoneDigits === '') {
            return null;
        }

        $normalizedPhone = UaeMobileNumber::normalize($phone);
        $strippedPhone = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '')";

        $matches = Employee::query()
            ->with('user')
            ->whereNotNull('phone')
            ->whereRaw("RIGHT({$strippedPhone}, 9) = ?", [substr($phoneDigits, -9)])
            ->get()
            ->filter(function (Employee $employee) use ($phoneDigits, $normalizedPhone): bool {
                $employeeDigits = preg_replace('/\D/', '', (string) $employee->phone) ?? '';

                return $employeeDigits === $phoneDigits
                    || (
                        $normalizedPhone !== null
                        && UaeMobileNumber::normalize($employee->phone) === $normalizedPhone
                    );
            });

        return $matches->count() === 1 ? $matches->first() : null;
    }

    #[OA\Get(
        path: '/api/v1/me',
        summary: 'Get authenticated user details',
        security: [['sanctum' => []]],
        tags: ['Authentication'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'User details, including all employee and employee profile fields shown in the admin profile',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'statusCode', type: 'integer'),
                        new OA\Property(property: 'message', type: 'string'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'id', type: 'integer'),
                                new OA\Property(property: 'name', type: 'string'),
                                new OA\Property(property: 'email', type: 'string'),
                                new OA\Property(property: 'roles', type: 'array', items: new OA\Items(type: 'string')),
                                new OA\Property(
                                    property: 'employee',
                                    type: 'object',
                                    description: 'Complete employment details and personal, contact, visa, and education profile fields; null when no employee record exists'
                                ),
                            ]
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load([
            'employee.user:id,name,email',
            'employee.department:id,name',
            'employee.organisation:id,org_name,short_name',
            'employee.officeLocation:id,office_name,city',
        ]);

        if ($user->employee !== null) {
            $employee = $user->employee;
            $profile = EmployeeProfile::query()
                ->where('employee_id', $employee->id)
                ->first();

            $employee->setAttribute(
                'division_name',
                Schema::connection('salescrm')->hasTable('divisions')
                    ? Division::query()
                        ->whereRaw('LOWER(code) = ?', [strtolower($employee->division)])
                        ->value('name')
                    : null,
            );
            $employee->setRelation('profileDetails', $profile);

            if ($profile !== null) {
                $countryIds = array_filter([
                    is_numeric($profile->nationality) ? (int) $profile->nationality : null,
                    $profile->home_country,
                ]);
                $countries = $countryIds === []
                    ? collect()
                    : DB::connection('salescrm')
                        ->table('countries')
                        ->whereIn('id', $countryIds)
                        ->pluck('name', 'id');

                if (is_numeric($profile->nationality)) {
                    $profile->setAttribute(
                        'nationality',
                        $countries[(int) $profile->nationality] ?? $profile->nationality,
                    );
                }

                $profile->setAttribute(
                    'home_country_name',
                    $profile->home_country ? ($countries[$profile->home_country] ?? null) : null,
                );
            }
        }

        return $this->successResponse(new UserResource($user));
    }

    #[OA\Patch(
        path: '/api/v1/me',
        summary: 'Update authenticated employee profile',
        security: [['sanctum' => []]],
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'John Doe'),
                    new OA\Property(property: 'personal_email', type: 'string', format: 'email'),
                    new OA\Property(property: 'personal_mobile', type: 'string', example: '+971501234567'),
                    new OA\Property(property: 'address_uae', type: 'string'),
                    new OA\Property(property: 'address_home', type: 'string'),
                    new OA\Property(property: 'emergency_contact_name', type: 'string'),
                    new OA\Property(property: 'emergency_relation', type: 'string'),
                    new OA\Property(property: 'emergency_mobile', type: 'string'),
                    new OA\Property(property: 'marital_status', type: 'string', enum: ['single', 'married', 'divorced', 'widowed']),
                    new OA\Property(property: 'blood_group', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Profile updated successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Employee record not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function updateMe(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employee = Employee::query()->where('user_id', $user->id)->first();

        if ($employee === null) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        $profileRules = collect(EmployeeProfileRules::rules())
            ->map(fn (array $rules): array => ['sometimes', ...$rules])
            ->all();

        $validated = $request->validate([
            ...$profileRules,
            'name' => ['sometimes', 'string', 'max:255'],
            'photo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if (array_key_exists('name', $validated)) {
            $user->update(['name' => $validated['name']]);
        }

        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('employees', 'public');
            $employee->update(['image_url' => $path]);
        }

        $profileFields = array_keys(EmployeeProfileRules::rules());
        $profileData = array_intersect_key($validated, array_flip($profileFields));

        if ($profileData !== []) {
            EmployeeProfile::query()->updateOrCreate(
                ['employee_id' => $employee->id],
                $profileData,
            );
        }

        $response = $this->me($request);
        $payload = $response->getData(true);

        return $this->successResponse($payload['data'] ?? null, 'Profile updated successfully.');
    }

    #[OA\Post(
        path: '/api/v1/logout',
        summary: 'User logout',
        security: [['sanctum' => []]],
        tags: ['Authentication'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'fcm_token', type: 'string', example: 'fcm-device-token'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Logged out successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $accessToken = $user?->currentAccessToken();

        if ($accessToken instanceof SanctumToken) {
            $accessToken->delete();
        }

        $fcmToken = trim((string) ($request->input('fcm_token') ?? $request->input('token') ?? ''));
        if ($user instanceof User && $fcmToken !== '') {
            app(NotificationService::class)->unregisterDeviceToken($user, $fcmToken);
        }

        return $this->successResponse(null, __('Logged out successfully.'));
    }
}
