@php
    $isEdit = $supplier->exists;
    $tipoActual = old('tipo', $supplier->tipo?->value ?? 'natural');
    $tipoActual = in_array($tipoActual, ['natural', 'juridica'], true) ? $tipoActual : 'natural';
    $inputClass = 'mt-1.5 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20';
@endphp

<div x-data="{ tipo: '{{ $tipoActual }}' }" class="grid gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-800">Tipo de proveedor</h2>
            </div>

            <div class="grid gap-3 p-5 sm:grid-cols-2">
                <label class="cursor-pointer rounded-xl border p-4 transition"
                    :class="tipo === 'natural' ? 'border-indigo-500 bg-indigo-50/60 ring-2 ring-indigo-500/20' : 'border-slate-200 hover:bg-slate-50'">
                    <input type="radio" name="tipo" value="natural" x-model="tipo" @checked($tipoActual === 'natural') class="sr-only">
                    <span class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                        <svg class="h-5 w-5 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z"/></svg>
                        Persona natural
                    </span>
                    <span class="mt-1 block text-xs text-slate-500">Datos de identificación personal requeridos para el registro.</span>
                </label>

                <label class="cursor-pointer rounded-xl border p-4 transition"
                    :class="tipo === 'juridica' ? 'border-indigo-500 bg-indigo-50/60 ring-2 ring-indigo-500/20' : 'border-slate-200 hover:bg-slate-50'">
                    <input type="radio" name="tipo" value="juridica" x-model="tipo" @checked($tipoActual === 'juridica') class="sr-only">
                    <span class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                        <svg class="h-5 w-5 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"/></svg>
                        Persona jurídica
                    </span>
                    <span class="mt-1 block text-xs text-slate-500">Datos fiscales y de representación legal requeridos para el registro.</span>
                </label>

                <div class="sm:col-span-2">
                    <x-input-error name="tipo" />
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-800">Datos del proveedor</h2>
                <p class="text-xs text-slate-500">La información se usa para identificar las obligaciones por pagar.</p>
            </div>

            <div class="grid gap-5 p-5 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="nombre" class="block text-sm font-medium text-slate-700">
                        <span x-text="tipo === 'juridica' ? 'Nombre o razón social' : 'Nombre completo'">Nombre completo</span>
                        <span class="text-rose-500">*</span>
                    </label>
                    <input id="nombre" name="nombre" type="text" required maxlength="160" value="{{ old('nombre', $supplier->nombre) }}"
                        class="{{ $inputClass }}"
                        :placeholder="tipo === 'juridica' ? 'Ej. Distribuidora El Salvador, S.A. de C.V.' : 'Ej. Juan Carlos Pérez López'"
                        placeholder="Ej. Distribuidora El Salvador, S.A. de C.V.">
                    <x-input-error name="nombre" />
                </div>

                {{-- Persona natural --}}
                <div x-show="tipo === 'natural'" x-cloak>
                    <label for="dui" class="block text-sm font-medium text-slate-700">DUI <span class="text-rose-500">*</span></label>
                    <input id="dui" name="dui" type="text" maxlength="10" value="{{ old('dui', $supplier->dui) }}"
                        class="{{ $inputClass }} font-mono"
                        :required="tipo === 'natural'"
                        :disabled="tipo !== 'natural'"
                        placeholder="00000000-0" inputmode="numeric">
                    <p class="mt-1 text-xs text-slate-400">Obligatorio. Formato: 8 dígitos, guion y dígito verificador.</p>
                    <x-input-error name="dui" />
                </div>

                {{-- Persona jurídica --}}
                <div x-show="tipo === 'juridica'" x-cloak>
                    <label for="nit" class="block text-sm font-medium text-slate-700">NIT <span class="text-rose-500">*</span></label>
                    <input id="nit" name="nit" type="text" maxlength="20" value="{{ old('nit', $supplier->nit) }}"
                        class="{{ $inputClass }} font-mono"
                        :required="tipo === 'juridica'"
                        :disabled="tipo !== 'juridica'"
                        placeholder="0614-123456-123-4">
                    <x-input-error name="nit" />
                </div>

                <div x-show="tipo === 'juridica'" x-cloak>
                    <label for="nrc" class="block text-sm font-medium text-slate-700">NRC <span class="text-rose-500">*</span></label>
                    <input id="nrc" name="nrc" type="text" maxlength="20" value="{{ old('nrc', $supplier->nrc) }}"
                        class="{{ $inputClass }} font-mono"
                        :required="tipo === 'juridica'"
                        :disabled="tipo !== 'juridica'"
                        placeholder="123456-7">
                    <x-input-error name="nrc" />
                </div>

                <div x-show="tipo === 'juridica'" x-cloak class="sm:col-span-2">
                    <label for="representante_legal" class="block text-sm font-medium text-slate-700">Representante legal <span class="text-rose-500">*</span></label>
                    <input id="representante_legal" name="representante_legal" type="text" maxlength="160" value="{{ old('representante_legal', $supplier->representante_legal) }}"
                        class="{{ $inputClass }}"
                        :required="tipo === 'juridica'"
                        :disabled="tipo !== 'juridica'"
                        placeholder="Ej. María Fernanda Gómez">
                    <x-input-error name="representante_legal" />
                </div>

                <div>
                    <label for="telefono" class="block text-sm font-medium text-slate-700">Teléfono</label>
                    <input id="telefono" name="telefono" type="text" maxlength="25" value="{{ old('telefono', $supplier->telefono) }}"
                        class="{{ $inputClass }}"
                        placeholder="7000-0000">
                    <x-input-error name="telefono" />
                </div>

                <div class="sm:col-span-2">
                    <label for="email" class="block text-sm font-medium text-slate-700">Correo electrónico</label>
                    <input id="email" name="email" type="email" maxlength="120" value="{{ old('email', $supplier->email) }}"
                        class="{{ $inputClass }}"
                        placeholder="proveedor@empresa.com">
                    <x-input-error name="email" />
                </div>

                <div class="sm:col-span-2">
                    <label for="direccion" class="block text-sm font-medium text-slate-700">Dirección</label>
                    <input id="direccion" name="direccion" type="text" maxlength="255" value="{{ old('direccion', $supplier->direccion) }}"
                        class="{{ $inputClass }}"
                        placeholder="Dirección completa del proveedor">
                    <x-input-error name="direccion" />
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-800">Notas internas</h2>
                <p class="text-xs text-slate-500">Opcional. No se incluye en los comprobantes PDF.</p>
            </div>
            <div class="p-5">
                <label for="notas" class="sr-only">Notas</label>
                <textarea id="notas" name="notas" rows="4" maxlength="2000"
                    class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20"
                    placeholder="Información adicional del proveedor, referencias, observaciones…">{{ old('notas', $supplier->notas) }}</textarea>
                <x-input-error name="notas" />
            </div>
        </section>
    </div>

    <div class="space-y-6">
        <section class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-800">Estado</h2>
                <p class="text-xs text-slate-500">Los proveedores inactivos no pueden recibir nuevas obligaciones.</p>
            </div>
            <div class="p-5">
                <input type="hidden" name="activo" value="0">
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-4 transition hover:bg-slate-50">
                    <input type="checkbox" name="activo" value="1" @checked(old('activo', $supplier->activo ?? true))
                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500/30">
                    <span>
                        <span class="block text-sm font-medium text-slate-800">Proveedor activo</span>
                        <span class="block text-xs text-slate-500">Permitir nuevas obligaciones y mostrarlo en los filtros.</span>
                    </span>
                </label>
                <x-input-error name="activo" />
            </div>
        </section>

        <div class="flex flex-col gap-2">
            <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-500">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>
                {{ $isEdit ? 'Guardar cambios' : 'Registrar proveedor' }}
            </button>
            <a href="{{ $isEdit ? route('suppliers.show', $supplier) : route('suppliers.index') }}" class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50">
                Cancelar
            </a>
        </div>
    </div>
</div>
