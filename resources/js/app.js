import './bootstrap';
import Alpine from 'alpinejs';

window.Alpine = Alpine;

const round2 = (value) => Math.round((Number(value) + Number.EPSILON) * 100) / 100;

const parseDate = (value) => {
    if (!value) {
        return null;
    }

    const parts = String(value).split('-').map(Number);

    if (parts.length !== 3 || parts.some(Number.isNaN)) {
        return null;
    }

    return new Date(parts[0], parts[1] - 1, parts[2]);
};

const addMonthsAnchored = (date, months) => {
    const next = new Date(date.getFullYear(), date.getMonth() + months, 1);
    const lastDay = new Date(next.getFullYear(), next.getMonth() + 1, 0).getDate();
    next.setDate(Math.min(date.getDate(), lastDay));

    return next;
};

const addDays = (date, days) => {
    const next = new Date(date.getTime());
    next.setDate(next.getDate() + days);

    return next;
};

const DIAS_POR_FRECUENCIA = { semanal: 7, bisemanal: 14, quincenal: 15 };

const nextDueDate = (frecuencia, base, numero) => {
    if (!base || numero === 1 || frecuencia === 'unico') {
        return base ? new Date(base.getTime()) : null;
    }

    const dias = DIAS_POR_FRECUENCIA[frecuencia];

    if (dias) {
        return addDays(base, dias * (numero - 1));
    }

    return addMonthsAnchored(base, numero - 1);
};

const FRECUENCIA_LABELS = {
    unico: 'Pago único',
    semanal: 'Cada semana',
    bisemanal: 'Cada dos semanas',
    quincenal: 'Cada 15 días',
    mensual: 'Cada mes',
    personalizada: 'Personalizada',
};

const formatDate = (date) => {
    if (!date) {
        return '—';
    }

    return new Intl.DateTimeFormat('es-SV', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    }).format(date);
};

const currency = (value) =>
    new Intl.NumberFormat('es-SV', {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: 2,
    }).format(Number(value) || 0);

document.addEventListener('alpine:init', () => {
    Alpine.data('receivableForm', (config = {}) => ({
        monto: config.monto ?? '',
        tasa: config.tasa ?? 8,
        tasaMora: config.tasaMora ?? 5,
        plazo: config.plazo ?? 30,
        frecuencia: config.frecuencia ?? 'mensual',
        tipoPlan: config.tipoPlan ?? 'tasa12',
        modalidad: config.modalidad ?? 'plan',
        fechaDesembolso: config.fechaDesembolso ?? '',
        fechaPrimerPago: config.fechaPrimerPago ?? '',
        fechaVencimiento: config.fechaVencimiento ?? '',
        clienteId: config.clienteId ?? '',
        errors: config.errors ?? {},

        init() {
            if (this.isIrregular) {
                this.frecuencia = 'unico';
                this.tasa = 0;
            }

            this.$watch('monto', () => this.syncPreview());
            this.$watch('tasa', () => this.syncPreview());
            this.$watch('plazo', () => this.syncPreview());
            this.$watch('tipoPlan', () => this.syncPreview());
            this.$watch('modalidad', (value) => {
                if (value === 'irregular') {
                    this.frecuencia = 'unico';
                    this.tasa = 0;
                } else {
                    this.tasa = config.tasa ?? 8;

                    if (this.frecuencia === 'unico') {
                        this.frecuencia = 'mensual';
                    }
                }

                this.syncPreview();
            });
            this.$watch('frecuencia', (value) => {
                if (value === 'unico' && !this.isIrregular) {
                    this.plazo = 1;
                }
                this.updateFirstPayment();
                this.syncPreview();
            });
            this.$watch('fechaDesembolso', () => {
                this.updateFirstPayment();
                this.syncPreview();
            });
            this.$watch('fechaPrimerPago', () => this.syncPreview());

            this.syncPreview();
        },

        get isIrregular() {
            return this.modalidad === 'irregular';
        },

        get isSingle() {
            return !this.isIrregular && this.frecuencia === 'unico';
        },

        get frecuenciaLabel() {
            return FRECUENCIA_LABELS[this.frecuencia] ?? 'Cada mes';
        },

        get schedule() {
            if (this.isIrregular) {
                return [];
            }

            const monto = Number(this.monto) || 0;
            const tasa = Number(this.tasa) || 0;
            const plazo = this.isSingle ? 1 : Math.max(1, parseInt(this.plazo, 10) || 1);

            if (monto <= 0 || plazo < 1) {
                return [];
            }

            const tasaPeriodo = tasa / 100 / (this.tipoPlan === 'tasa365' ? 365 : 12);
            const pagoExacto = tasaPeriodo > 0
                ? (monto * tasaPeriodo) / (1 - Math.pow(1 + tasaPeriodo, -plazo))
                : monto / plazo;
            const cuotaObjetivo = round2(pagoExacto);
            const total = round2(pagoExacto * plazo);
            const interesTotal = round2(total - monto);

            let saldoExacto = monto;
            let saldoMostrado = monto;
            let fecha = parseDate(this.fechaPrimerPago);
            const rows = [];

            if (!fecha) {
                fecha = parseDate(this.fechaDesembolso);

                if (fecha) {
                    fecha = nextDueDate(this.frecuencia, fecha, 2);
                }
            }

            const fechaBase = fecha ? new Date(fecha.getTime()) : null;

            for (let numero = 1; numero <= plazo; numero++) {
                const fechaVencimiento = nextDueDate(this.frecuencia, fechaBase, numero);

                const interesExacto = saldoExacto * tasaPeriodo;
                const capitalExacto = numero === plazo
                    ? saldoExacto
                    : pagoExacto - interesExacto;

                const interes = round2(interesExacto);
                let capital = numero === plazo
                    ? 0
                    : round2(cuotaObjetivo - interes);

                if (numero < plazo) {
                    if (capital > saldoMostrado) {
                        capital = saldoMostrado;
                    }

                    if (capital < 0) {
                        capital = 0;
                    }

                    saldoMostrado = round2(saldoMostrado - capital);
                }

                rows.push({
                    numero,
                    fecha: formatDate(fechaVencimiento),
                    cuota: numero === plazo
                        ? round2(interes + capital)
                        : cuotaObjetivo,
                    interes,
                    capital: round2(capital),
                    saldo: numero === plazo ? 0 : Math.max(saldoMostrado, 0),
                });

                saldoExacto -= capitalExacto;
            }

            const anteriores = rows.slice(0, -1);
            const sumaCapitales = round2(anteriores.reduce((sum, row) => sum + row.capital, 0));
            const sumaIntereses = round2(anteriores.reduce((sum, row) => sum + row.interes, 0));
            const ultima = rows[rows.length - 1];

            ultima.capital = round2(monto - sumaCapitales);
            ultima.interes = round2(interesTotal - sumaIntereses);
            ultima.cuota = round2(ultima.capital + ultima.interes);
            ultima.saldo = 0;

            return rows;
        },

        get summary() {
            if (this.isIrregular) {
                return {
                    cuota: 0,
                    interes: 0,
                    total: round2(Number(this.monto) || 0),
                    plazo: Math.max(1, parseInt(this.plazo, 10) || 0),
                };
            }

            const rows = this.schedule;

            if (!rows.length) {
                return { cuota: 0, interes: 0, total: 0, plazo: 0 };
            }

            const total = round2(rows.reduce((sum, row) => sum + row.cuota, 0));
            const interes = round2(rows.reduce((sum, row) => sum + row.interes, 0));

            return {
                cuota: rows[0].cuota,
                interes,
                total,
                plazo: rows.length,
            };
        },

        updateFirstPayment() {
            if (this.isIrregular) {
                return;
            }

            const desembolso = parseDate(this.fechaDesembolso);

            if (!desembolso) {
                return;
            }

            const next = nextDueDate(this.frecuencia, desembolso, 2);
            const month = String(next.getMonth() + 1).padStart(2, '0');
            const day = String(next.getDate()).padStart(2, '0');

            this.fechaPrimerPago = `${next.getFullYear()}-${month}-${day}`;
        },

        syncPreview() {
            // Los valores derivados se calculan mediante getters reactivos.
        },

        money(value) {
            return currency(value);
        },

        number(value) {
            return new Intl.NumberFormat('es-SV', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            }).format(Number(value) || 0);
        },

        formatDate(value) {
            return formatDate(parseDate(value));
        },
    }));

    Alpine.data('paymentModal', (config = {}) => ({
        open: false,
        monto: '',
        montoMora: '',
        fecha: config.today ?? '',
        metodo: config.defaultMethod ?? 'efectivo',
        referencia: '',
        notas: '',
        installmentId: '',
        installmentLabel: '',
        errors: config.errors ?? {},

        get efectivo() {
            return round2(Number(this.monto) || 0);
        },

        get moraAsignada() {
            return round2(Number(this.montoMora) || 0);
        },

        get totalCuotas() {
            return Math.max(round2(this.efectivo - this.moraAsignada), 0);
        },

        show(preset = null) {
            this.monto = preset?.monto ?? '';
            this.montoMora = preset?.mora ?? '';
            this.installmentId = preset?.id ?? '';
            this.installmentLabel = preset?.label ?? '';
            this.fecha = config.today ?? '';
            this.metodo = config.defaultMethod ?? 'efectivo';
            this.referencia = '';
            this.notas = '';

            this.open = true;

            this.$nextTick(() => this.$refs.montoInput?.focus());
        },

        close() {
            this.open = false;
        },

        money(value) {
            return currency(value);
        },
    }));

    Alpine.data('payablePaymentModal', (config = {}) => ({
        open: false,
        monto: '',
        concepto: config.concepto ?? '',
        fecha: config.today ?? '',
        metodo: config.defaultMethod ?? 'efectivo',
        referencia: '',
        notas: '',
        facturaError: '',
        maxFacturaKb: config.maxFacturaKb ?? 10240,
        invoiceOpen: false,
        invoiceAction: '',
        invoicePayment: '',
        invoiceReplace: false,

        show(preset = null) {
            this.monto = preset?.monto ?? '';
            this.concepto = preset?.concepto ?? config.concepto ?? '';
            this.fecha = config.today ?? '';
            this.metodo = config.defaultMethod ?? 'efectivo';
            this.referencia = '';
            this.notas = '';
            this.facturaError = '';
            this.open = true;

            this.$nextTick(() => {
                if (this.$refs.facturaInput) {
                    this.$refs.facturaInput.value = '';
                }

                this.$refs.montoInput?.focus();
            });
        },

        close() {
            this.open = false;
            this.facturaError = '';

            if (this.$refs.facturaInput) {
                this.$refs.facturaInput.value = '';
            }
        },

        openInvoice(dataset = {}) {
            this.invoiceAction = dataset.action ?? '';
            this.invoicePayment = dataset.label ?? '';
            this.invoiceReplace = dataset.replace === '1';
            this.facturaError = '';
            this.invoiceOpen = true;

            this.$nextTick(() => {
                if (this.$refs.invoiceInput) {
                    this.$refs.invoiceInput.value = '';
                }
            });
        },

        closeInvoice() {
            this.invoiceOpen = false;
            this.facturaError = '';

            if (this.$refs.invoiceInput) {
                this.$refs.invoiceInput.value = '';
            }
        },

        validateInvoice(event) {
            const input = event.target;
            this.facturaError = '';

            const file = input.files?.[0];

            if (!file) {
                return;
            }

            if (file.type && file.type !== 'application/pdf') {
                this.facturaError = 'La factura debe ser un archivo PDF.';
            } else if (file.size > this.maxFacturaKb * 1024) {
                this.facturaError = 'La factura no puede superar los 10 MB.';
            }

            if (this.facturaError) {
                input.value = '';
            }
        },

        money(value) {
            return currency(value);
        },
    }));

    Alpine.data('confirmAction', () => ({
        open: false,
        message: '¿Confirmas esta acción?',
        onConfirm: null,

        ask(message, callback) {
            this.message = message;
            this.onConfirm = callback;
            this.open = true;
        },

        confirm() {
            const callback = this.onConfirm;
            this.onConfirm = null;
            this.open = false;
            callback?.();
        },
    }));
});

Alpine.start();
