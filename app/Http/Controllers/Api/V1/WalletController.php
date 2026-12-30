<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SalesCrm\Employee;
use App\Services\EmployeeWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class WalletController extends Controller
{
    #[OA\Get(
        path: '/api/v1/wallet',
        summary: 'Get authenticated employee wallet summary (Salary, Rewards, Benefits, Deductions & Net Average Earning per Month)',
        security: [['sanctum' => []]],
        tags: ['Wallet'],
        responses: [
            new OA\Response(response: 200, description: 'Wallet summary fetched successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Employee record not found'),
        ]
    )]
    public function index(Request $request, EmployeeWalletService $walletService): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return $this->errorResponse('Unauthenticated.', 401);
        }

        $employee = Employee::query()
            ->where('user_id', $user->id)
            ->first();

        if (! $employee) {
            return $this->errorResponse('Employee record not found.', 404);
        }

        return $this->successResponse(
            $walletService->summaryForEmployee($employee),
            'Employee wallet summary fetched successfully.'
        );
    }
}
