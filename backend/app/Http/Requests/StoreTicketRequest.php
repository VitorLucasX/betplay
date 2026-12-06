<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'stake' => ['required'],
            'selections' => ['required', 'array', 'min:1', 'max:20'],
            'selections.*.fixture_id' => ['required', 'integer', 'min:1'],
            'selections.*.market' => ['required', 'string', 'in:result'],
            'selections.*.selection' => ['required', 'string', 'in:home,draw,away'],
            'selections.*.odd' => ['required', 'regex:/^\d+\.\d{2}$/'],
            'selections.*.line' => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'stake.required' => 'Informe o valor da aposta.',
            'selections.required' => 'Adicione ao menos uma seleção.',
            'selections.min' => 'Adicione ao menos uma seleção.',
            'selections.max' => 'O bilhete aceita no máximo 20 seleções.',
            'selections.*.fixture_id.required' => 'Informe a partida.',
            'selections.*.fixture_id.integer' => 'Informe a partida.',
            'selections.*.market.required' => 'Informe o mercado.',
            'selections.*.market.in' => 'Mercado inválido.',
            'selections.*.selection.required' => 'Informe a seleção.',
            'selections.*.selection.in' => 'Seleção inválida.',
            'selections.*.odd.required' => 'Informe a odd.',
            'selections.*.odd.regex' => 'A odd informada é inválida.',
        ];
    }
}
