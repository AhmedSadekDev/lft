<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SupplierInvoiceTotalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupplierInvoiceTotalController extends Controller
{
    public function __invoke(Request $request, SupplierInvoiceTotalService $totals): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'supplier_invoice_number' => ['required', 'string', 'max:255'],
            'exclude_receipt_id' => ['nullable', 'integer'],
            'exclude_booking_service_id' => ['nullable', 'integer'],
        ]);

        $invoiceNumber = trim((string) $validated['supplier_invoice_number']);
        if ($invoiceNumber === '') {
            return response()->json([
                'message' => 'رقم فاتورة المورد مطلوب.',
            ], 422);
        }

        return response()->json($totals->summarize(
            (int) $validated['supplier_id'],
            $invoiceNumber,
            isset($validated['exclude_receipt_id']) ? (int) $validated['exclude_receipt_id'] : null,
            isset($validated['exclude_booking_service_id']) ? (int) $validated['exclude_booking_service_id'] : null,
        ));
    }
}
