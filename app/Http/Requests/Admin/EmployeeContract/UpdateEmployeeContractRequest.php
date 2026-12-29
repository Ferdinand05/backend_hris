<?php

namespace App\Http\Requests\Admin\EmployeeContract;

use App\Enums\ContractStatus;
use App\Enums\ContractType;
use App\Models\EmployeeContract;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEmployeeContractRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $contract = $this->currentContract();

        $contractNumberUnique = Rule::unique('employee_contracts', 'contract_number');
        if ($contract) {
            $contractNumberUnique->ignore($contract);
        }

        return [
            'contract_number' => ['sometimes', 'required', 'string', 'max:50', $contractNumberUnique],
            'contract_type' => ['sometimes', 'required', Rule::enum(ContractType::class)],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', 'required', Rule::enum(ContractStatus::class)],
            'document_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /**
     * Get the "after" validation callables for the request.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateContractDates($validator, $this->currentContract());
            },
        ];
    }

    private function validateContractDates(Validator $validator, ?EmployeeContract $contract): void
    {
        if ($validator->errors()->hasAny(['contract_type', 'start_date', 'end_date'])) {
            return;
        }

        $contractType = $this->exists('contract_type') ? $this->input('contract_type') : $contract?->contract_type?->value;
        $startDate = $this->exists('start_date') ? $this->input('start_date') : $contract?->start_date?->toDateString();
        $endDate = $this->exists('end_date') ? $this->input('end_date') : $contract?->end_date?->toDateString();

        if ($contractType === ContractType::Pkwt->value && ($endDate === null || $endDate === '')) {
            $validator->errors()->add('end_date', 'Tanggal selesai wajib diisi untuk kontrak PKWT.');

            return;
        }

        if ($startDate && $endDate && Carbon::parse($endDate)->lt(Carbon::parse($startDate))) {
            $validator->errors()->add('end_date', 'Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }
    }

    private function currentContract(): ?EmployeeContract
    {
        $contract = $this->route('contract');

        if ($contract instanceof EmployeeContract) {
            return $contract;
        }

        return is_numeric($contract) ? EmployeeContract::find($contract) : null;
    }
}
