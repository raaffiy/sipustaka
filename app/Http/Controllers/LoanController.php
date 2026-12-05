<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLoanRequest;
use App\Http\Requests\UpdateLoanRequest;
use App\Models\Loan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanController extends Controller
{
    /**
     * List all loan records with related book and user summary.
     */
    public function index(): JsonResponse
    {
        $loans = Loan::with(['book', 'user:id,name,email'])
            ->latest()
            ->get();

        return response()->json($loans);
    }

    /**
     * Store a newly created loan for the authenticated user.
     */
    public function store(StoreLoanRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['status'] = $data['status'] ?? 'Dipinjam';

        $loan = $request->user()->loans()->create($data);
        $loan->load(['book', 'user:id,name,email']);

        return response()->json($loan, 201);
    }

    /**
     * Display the specified loan record.
     */
    public function show(int|string $id): JsonResponse
    {
        $loan = $this->findLoan($id)->load(['book', 'user:id,name,email']);

        return response()->json($loan);
    }

    /**
     * Update the specified loan owned by the authenticated user.
     */
    public function update(UpdateLoanRequest $request, int|string $id): JsonResponse
    {
        $loan = $this->findOwnedLoan($request, $id);
        $loan->update($request->validated());

        return response()->json($loan->fresh(['book', 'user:id,name,email']));
    }

    /**
     * Remove the specified loan owned by the authenticated user.
     */
    public function destroy(Request $request, int|string $id): JsonResponse
    {
        $this->findOwnedLoan($request, $id)->delete();

        return response()->json(['message' => 'Data peminjaman berhasil dihapus']);
    }

    /**
     * Find a loan by ID or abort with 404.
     */
    private function findLoan(int|string $id): Loan
    {
        $loan = Loan::find($id);

        if (! $loan) {
            abort(404, 'Data peminjaman tidak ditemukan');
        }

        return $loan;
    }

    /**
     * Find a loan and verify that it belongs to the authenticated user.
     */
    private function findOwnedLoan(Request $request, int|string $id): Loan
    {
        $loan = $this->findLoan($id);

        if ((int) $loan->user_id !== (int) $request->user()->id) {
            abort(403, 'Anda tidak memiliki izin untuk mengubah peminjaman ini');
        }

        return $loan;
    }
}

