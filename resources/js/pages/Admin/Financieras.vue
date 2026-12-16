<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { ExternalLink, Loader2, Pencil, RefreshCw, Sparkles, Trash2 } from '@lucide/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import FormFieldError from '@/components/ui/FormFieldError.vue';
import Input from '@/components/ui/Input.vue';
import Label from '@/components/ui/Label.vue';

defineOptions({ layout: AdminLayout });

interface FinancieraItem {
    id: string;
    slug: string;
    nombre: string;
    tipo: string;
    vehicle_condition: string;
    brand_scope: string[] | null;
    max_vehicle_age: number | null;
    requires_membership: boolean;
    aplica_para: string | null;
    url: string | null;
    tasa_min: number | null;
    tasa_max: number | null;
    cat_min: number | null;
    cat_max: number | null;
    enganche_pct: number | null;
    plazo_max: number | null;
    score_min: number | null;
    destacado: boolean;
    contacto: string | null;
    notas: string | null;
    politicas_url: string | null;
    politicas_resumen: string | null;
    politicas_synced_at: string | null;
    orden: number;
    activo: boolean;
    credit_applications_count?: number;
}

const props = defineProps<{
    financieras: FinancieraItem[];
    canManage?: boolean;
    canDelete?: boolean;
}>();

const editingId = ref<string | null>(null);
const syncingId = ref<string | null>(null);
const itemToDelete = ref<FinancieraItem | null>(null);
const deleting = ref(false);

const initialValues = () => ({
    nombre: '',
    slug: '',
    tipo: 'banco',
    vehicle_condition: 'any',
    brand_scope: '',
    max_vehicle_age: '' as number | string,
    requires_membership: false,
    aplica_para: '',
    url: '',
    tasa_min: '' as number | string,
    tasa_max: '' as number | string,
    cat_min: '' as number | string,
    cat_max: '' as number | string,
    enganche_pct: '' as number | string,
    plazo_max: '' as number | string,
    score_min: '' as number | string,
    destacado: false,
    contacto: '',
    notas: '',
    politicas_url: '',
    politicas_resumen: '',
    orden: 0 as number | string,
    activo: true,
});

const form = useForm(initialValues());

const editingItem = computed(() =>
    editingId.value ? props.financieras.find((item) => item.id === editingId.value) ?? null : null,
);

const reset = () => {
    editingId.value = null;
    form.defaults(initialValues());
    form.reset();
    form.clearErrors();
};

const edit = (item: FinancieraItem) => {
    if (!props.canManage) return;
    editingId.value = item.id;
    form.clearErrors();
    form.nombre = item.nombre;
    form.slug = item.slug;
    form.tipo = item.tipo;
    form.vehicle_condition = item.vehicle_condition;
    form.brand_scope = (item.brand_scope ?? []).join(', ');
    form.max_vehicle_age = item.max_vehicle_age ?? '';
    form.requires_membership = item.requires_membership;
    form.aplica_para = item.aplica_para ?? '';
    form.url = item.url ?? '';
    form.tasa_min = item.tasa_min ?? '';
    form.tasa_max = item.tasa_max ?? '';
    form.cat_min = item.cat_min ?? '';
    form.cat_max = item.cat_max ?? '';
    form.enganche_pct = item.enganche_pct ?? '';
    form.plazo_max = item.plazo_max ?? '';
    form.score_min = item.score_min ?? '';
    form.destacado = item.destacado;
    form.contacto = item.contacto ?? '';
    form.notas = item.notas ?? '';
    form.politicas_url = item.politicas_url ?? '';
    form.politicas_resumen = item.politicas_resumen ?? '';
    form.orden = item.orden;
    form.activo = item.activo;
};

const toNullableNumber = (value: number | string): number | null => {
    if (value === '' || value === null || value === undefined) {
        return null;
    }

    const parsed = Number(value);

    return Number.isFinite(parsed) ? parsed : null;
};

const submit = () => {
    if (!props.canManage) return;

    const transformed = form.transform((data) => ({
        ...data,
        max_vehicle_age: toNullableNumber(data.max_vehicle_age),
        tasa_min: toNullableNumber(data.tasa_min),
        tasa_max: toNullableNumber(data.tasa_max),
        cat_min: toNullableNumber(data.cat_min),
        cat_max: toNullableNumber(data.cat_max),
        enganche_pct: toNullableNumber(data.enganche_pct),
        plazo_max: toNullableNumber(data.plazo_max),
        score_min: toNullableNumber(data.score_min),
        orden: toNullableNumber(data.orden) ?? 0,
    }));

    if (editingId.value) {
        transformed.patch(`/admin/financieras/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: reset,
        });
    } else {
        transformed.post('/admin/financieras', {
            preserveScroll: true,
            onSuccess: reset,
        });
    }
};

const syncPolicies = (item: FinancieraItem) => {
    if (!props.canManage || syncingId.value) {
        return;
    }

    syncingId.value = item.id;
    router.post(
        `/admin/financieras/${item.id}/sync-politicas`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                if (editingId.value === item.id) {
                    const updated = props.financieras.find((entry) => entry.id === item.id);
                    if (updated) {
                        edit(updated);
                    }
                }
            },
            onFinish: () => {
                syncingId.value = null;
            },
        },
    );
};

const askDestroy = (item: FinancieraItem) => {
    if (!props.canDelete) return;
    itemToDelete.value = item;
};

const confirmDestroy = () => {
    if (!itemToDelete.value || !props.canDelete || (itemToDelete.value.credit_applications_count ?? 0) > 0) return;

    const target = itemToDelete.value;
    deleting.value = true;
    router.delete(`/admin/financieras/${target.id}`, {
        preserveScroll: true,
        onError: (errors) => {
            const first = Object.values(errors)[0];
            toast.error(first || 'No se pudo eliminar la financiera.');
        },
        onSuccess: () => {
            if (editingId.value === target.id) {
                reset();
            }
            itemToDelete.value = null;
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};

const deactivateInstead = (item: FinancieraItem) => {
    if (!props.canManage) return;
    router.patch(
        `/admin/financieras/${item.id}`,
        {
            nombre: item.nombre,
            slug: item.slug,
            tipo: item.tipo,
            vehicle_condition: item.vehicle_condition,
            brand_scope: (item.brand_scope ?? []).join(', '),
            max_vehicle_age: item.max_vehicle_age,
            requires_membership: item.requires_membership,
            aplica_para: item.aplica_para,
            url: item.url,
            tasa_min: item.tasa_min,
            tasa_max: item.tasa_max,
            cat_min: item.cat_min,
            cat_max: item.cat_max,
            enganche_pct: item.enganche_pct,
            plazo_max: item.plazo_max,
            score_min: item.score_min,
            destacado: item.destacado,
            contacto: item.contacto,
            notas: item.notas,
            politicas_url: item.politicas_url,
            politicas_resumen: item.politicas_resumen,
            orden: item.orden,
            activo: false,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                itemToDelete.value = null;
            },
        },
    );
};
</script>

<template>
    <div class="mx-auto max-w-[1400px]">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-3xl font-semibold tracking-tight">Financieras</h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Bancos y financieras mostradas en el comparador de crédito y analizadas por la IA.
                </p>
            </div>
            <Button v-if="canManage && editingId" type="button" variant="outline" size="sm" @click="reset">
                Nueva financiera
            </Button>
        </div>

        <div class="mt-6 grid gap-6" :class="canManage ? 'lg:grid-cols-[400px_1fr]' : ''">
            <form v-if="canManage" class="rounded-2xl border border-border bg-card/50 p-5" @submit.prevent="submit">
                <h2 class="font-semibold">{{ editingId ? 'Editar financiera' : 'Nueva financiera' }}</h2>
                <div class="mt-4 space-y-3">
                    <div>
                        <Label for="fin-nombre">Nombre *</Label>
                        <Input id="fin-nombre" v-model="form.nombre" :invalid="Boolean(form.errors.nombre)" class="mt-1.5" placeholder="Ej. BBVA Auto" />
                        <FormFieldError :message="form.errors.nombre" />
                    </div>
                    <div>
                        <Label for="fin-slug">Slug</Label>
                        <Input id="fin-slug" v-model="form.slug" :invalid="Boolean(form.errors.slug)" class="mt-1.5" placeholder="Se genera automáticamente" />
                        <FormFieldError :message="form.errors.slug" />
                    </div>
                    <div>
                        <Label for="fin-tipo">Tipo</Label>
                        <select id="fin-tipo" v-model="form.tipo" class="mt-1.5 h-11 w-full rounded-xl border border-input bg-background px-3 text-sm">
                            <option value="banco">Banco</option>
                            <option value="financiera_marca">Financiera de marca</option>
                            <option value="autofinanciamiento">Autofinanciamiento</option>
                            <option value="prendaria">Prendaria</option>
                            <option value="fintech">Fintech</option>
                        </select>
                        <FormFieldError :message="form.errors.tipo" />
                    </div>
                    <div>
                        <Label for="fin-condition">Condición del auto</Label>
                        <select id="fin-condition" v-model="form.vehicle_condition" class="mt-1.5 h-11 w-full rounded-xl border border-input bg-background px-3 text-sm">
                            <option value="any">Nuevos y seminuevos</option>
                            <option value="new">Solo nuevos</option>
                            <option value="used">Solo seminuevos</option>
                        </select>
                        <FormFieldError :message="form.errors.vehicle_condition" />
                    </div>
                    <div>
                        <Label for="fin-brands">Marcas permitidas (slugs separados por coma)</Label>
                        <Input id="fin-brands" v-model="form.brand_scope" class="mt-1.5" placeholder="volkswagen, audi, seat" />
                        <FormFieldError :message="form.errors.brand_scope" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label for="fin-age">Edad máx. del auto</Label>
                            <Input id="fin-age" v-model="form.max_vehicle_age" type="number" min="0" class="mt-1.5" />
                            <FormFieldError :message="form.errors.max_vehicle_age" />
                        </div>
                        <label class="flex items-center gap-2 pt-6 text-sm">
                            <input v-model="form.requires_membership" type="checkbox" /> Requiere membresía
                        </label>
                    </div>
                    <div>
                        <Label for="fin-aplica">Aplica para</Label>
                        <Input id="fin-aplica" v-model="form.aplica_para" class="mt-1.5" placeholder="Autos nuevos y seminuevos" />
                        <FormFieldError :message="form.errors.aplica_para" />
                    </div>
                    <div>
                        <Label for="fin-url">URL del sitio</Label>
                        <Input id="fin-url" v-model="form.url" :invalid="Boolean(form.errors.url)" type="url" class="mt-1.5" placeholder="https://www.ejemplo.com" />
                        <FormFieldError :message="form.errors.url" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <Label for="fin-tasa-min">Tasa mín.</Label>
                            <Input id="fin-tasa-min" v-model="form.tasa_min" :invalid="Boolean(form.errors.tasa_min)" type="number" step="0.01" class="mt-1.5" />
                            <FormFieldError :message="form.errors.tasa_min" />
                        </div>
                        <div>
                            <Label for="fin-tasa-max">Tasa máx.</Label>
                            <Input id="fin-tasa-max" v-model="form.tasa_max" :invalid="Boolean(form.errors.tasa_max)" type="number" step="0.01" class="mt-1.5" />
                            <FormFieldError :message="form.errors.tasa_max" />
                        </div>
                        <div>
                            <Label for="fin-cat-min">CAT mín.</Label>
                            <Input id="fin-cat-min" v-model="form.cat_min" :invalid="Boolean(form.errors.cat_min)" type="number" step="0.01" class="mt-1.5" />
                            <FormFieldError :message="form.errors.cat_min" />
                        </div>
                        <div>
                            <Label for="fin-cat-max">CAT máx.</Label>
                            <Input id="fin-cat-max" v-model="form.cat_max" :invalid="Boolean(form.errors.cat_max)" type="number" step="0.01" class="mt-1.5" />
                            <FormFieldError :message="form.errors.cat_max" />
                        </div>
                        <div>
                            <Label for="fin-enganche">Enganche %</Label>
                            <Input id="fin-enganche" v-model="form.enganche_pct" type="number" min="0" class="mt-1.5" />
                            <FormFieldError :message="form.errors.enganche_pct" />
                        </div>
                        <div>
                            <Label for="fin-plazo">Plazo máx.</Label>
                            <Input id="fin-plazo" v-model="form.plazo_max" type="number" min="1" class="mt-1.5" />
                            <FormFieldError :message="form.errors.plazo_max" />
                        </div>
                        <div>
                            <Label for="fin-score">Score mín.</Label>
                            <Input id="fin-score" v-model="form.score_min" type="number" min="0" class="mt-1.5" />
                            <FormFieldError :message="form.errors.score_min" />
                        </div>
                        <div>
                            <Label for="fin-orden">Orden</Label>
                            <Input id="fin-orden" v-model="form.orden" type="number" min="0" class="mt-1.5" />
                            <FormFieldError :message="form.errors.orden" />
                        </div>
                    </div>

                    <div class="rounded-xl border border-border bg-background/60 p-3 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <Label for="fin-politicas-url" class="flex items-center gap-1.5">
                                <Sparkles class="h-3.5 w-3.5 text-primary" /> URL de políticas (IA)
                            </Label>
                            <button
                                v-if="editingItem"
                                type="button"
                                :disabled="syncingId === editingItem.id"
                                class="inline-flex items-center gap-1 text-[11px] font-bold text-primary hover:underline disabled:opacity-50"
                                @click="syncPolicies(editingItem)"
                            >
                                <Loader2 v-if="syncingId === editingItem.id" class="h-3 w-3 animate-spin" />
                                <RefreshCw v-else class="h-3 w-3" />
                                {{ syncingId === editingItem.id ? 'Buscando…' : form.politicas_url ? 'Leer URL' : 'Buscar con IA' }}
                            </button>
                        </div>
                        <Input
                            id="fin-politicas-url"
                            v-model="form.politicas_url"
                            :invalid="Boolean(form.errors.politicas_url)"
                            type="url"
                            placeholder="https://banco.com/credito-automotriz/politicas"
                        />
                        <p class="text-[11px] text-muted-foreground">
                            Opcional. Si queda vacía, la IA buscará automáticamente las políticas de esta financiera al evaluar créditos.
                        </p>
                        <FormFieldError :message="form.errors.politicas_url" />

                        <div>
                            <Label for="fin-politicas-resumen">Resumen de políticas para IA (opcional)</Label>
                            <textarea
                                id="fin-politicas-resumen"
                                v-model="form.politicas_resumen"
                                rows="3"
                                placeholder="Se llena automáticamente al sincronizar o puedes escribirlo manualmente."
                                class="mt-1.5 w-full rounded-xl border border-input bg-background px-3 py-2 text-xs"
                            />
                            <FormFieldError :message="form.errors.politicas_resumen" />
                        </div>
                    </div>

                    <div>
                        <Label for="fin-contacto">Contacto</Label>
                        <Input id="fin-contacto" v-model="form.contacto" class="mt-1.5" />
                        <FormFieldError :message="form.errors.contacto" />
                    </div>
                    <div>
                        <Label for="fin-notas">Notas</Label>
                        <textarea id="fin-notas" v-model="form.notas" rows="2" class="mt-1.5 w-full rounded-xl border border-input bg-background px-3 py-2 text-sm" />
                        <FormFieldError :message="form.errors.notas" />
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.destacado" type="checkbox" /> Destacada</label>
                    <label class="flex items-center gap-2 text-sm"><input v-model="form.activo" type="checkbox" /> Activa</label>
                </div>
                <div class="mt-5 flex gap-2">
                    <Button type="submit" :disabled="form.processing">
                        <Loader2 v-if="form.processing" class="h-4 w-4 animate-spin" />
                        {{ editingId ? 'Guardar cambios' : 'Crear financiera' }}
                    </Button>
                    <Button v-if="editingId" type="button" variant="ghost" :disabled="form.processing" @click="reset">Cancelar</Button>
                </div>
            </form>

            <div class="overflow-x-auto rounded-2xl border border-border bg-card/50">
                <table class="w-full min-w-[820px] text-sm">
                    <thead class="border-b border-border text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <tr>
                            <th class="p-4">Financiera</th>
                            <th class="p-4">Sitio web</th>
                            <th class="p-4">Tipo</th>
                            <th class="p-4">Tasa</th>
                            <th class="p-4">Plazo</th>
                            <th class="p-4">Políticas IA</th>
                            <th class="p-4">Activa</th>
                            <th v-if="canManage || canDelete" class="p-4 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="item in financieras" :key="item.id">
                            <td class="p-4">
                                <p class="font-medium">{{ item.nombre }} <span v-if="item.destacado" class="text-xs text-primary">★</span></p>
                                <p class="text-xs text-muted-foreground">{{ item.slug }}</p>
                            </td>
                            <td class="p-4">
                                <a
                                    v-if="item.url"
                                    :href="item.url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                                >
                                    Sitio oficial <ExternalLink class="h-3 w-3" />
                                </a>
                                <span v-else class="text-xs text-muted-foreground">—</span>
                            </td>
                            <td class="p-4 text-muted-foreground">{{ item.tipo }}</td>
                            <td class="p-4 text-muted-foreground">{{ item.tasa_min ?? '—' }}% – {{ item.tasa_max ?? '—' }}%</td>
                            <td class="p-4 text-muted-foreground">{{ item.plazo_max ?? '—' }} meses</td>
                            <td class="p-4">
                                <div class="flex flex-col items-start gap-1">
                                    <a
                                        v-if="item.politicas_url"
                                        :href="item.politicas_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                                    >
                                        Ver URL <ExternalLink class="h-3 w-3" />
                                    </a>
                                    <span
                                        class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                        :class="item.politicas_resumen ? 'bg-emerald-500/10 text-emerald-500' : 'bg-muted text-muted-foreground'"
                                    >
                                        {{ item.politicas_resumen ? 'Resumen listo' : 'Auto IA' }}
                                    </span>
                                </div>
                            </td>
                            <td class="p-4">
                                <span
                                    class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase"
                                    :class="item.activo ? 'bg-emerald-500/10 text-emerald-400' : 'bg-rose-500/10 text-rose-400'"
                                >
                                    {{ item.activo ? 'Activa' : 'Inactiva' }}
                                </span>
                            </td>
                            <td v-if="canManage || canDelete" class="p-4">
                                <div class="flex justify-end gap-1">
                                    <Button
                                        v-if="canManage"
                                        variant="ghost"
                                        size="sm"
                                        :title="item.politicas_url ? 'Leer políticas desde URL' : 'Buscar políticas con IA'"
                                        :disabled="syncingId === item.id"
                                        @click="syncPolicies(item)"
                                    >
                                        <Loader2 v-if="syncingId === item.id" class="h-4 w-4 animate-spin text-primary" />
                                        <RefreshCw v-else class="h-4 w-4 text-primary" />
                                    </Button>
                                    <Button v-if="canManage" variant="ghost" size="sm" @click="edit(item)"><Pencil class="h-4 w-4" /></Button>
                                    <Button v-if="canDelete" variant="ghost" size="sm" class="text-destructive" @click="askDestroy(item)"><Trash2 class="h-4 w-4" /></Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div
            v-if="itemToDelete"
            class="fixed inset-0 z-50 grid place-items-center bg-secondary/60 p-4 backdrop-blur-sm"
            @click.self="itemToDelete = null"
        >
            <div class="w-full max-w-md rounded-3xl border border-border bg-card p-6 shadow-elegant">
                <h2 class="text-lg font-black text-secondary">Eliminar financiera</h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    ¿Seguro que deseas eliminar <strong class="text-secondary">{{ itemToDelete.nombre }}</strong>? Esta acción no se puede deshacer.
                </p>

                <div
                    v-if="(itemToDelete.credit_applications_count ?? 0) > 0"
                    class="mt-4 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900"
                >
                    <p class="font-bold">
                        Esta financiera tiene {{ itemToDelete.credit_applications_count }} solicitud(es) de crédito asociadas.
                    </p>
                    <p class="mt-1">
                        Para proteger el historial, no puede eliminarse directamente. Puedes desactivarla para ocultarla de nuevas solicitudes.
                    </p>
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <Button variant="outline" @click="itemToDelete = null">Cancelar</Button>
                    <Button
                        v-if="(itemToDelete.credit_applications_count ?? 0) > 0 && canManage"
                        variant="default"
                        @click="deactivateInstead(itemToDelete)"
                    >
                        Desactivar en su lugar
                    </Button>
                    <Button
                        v-else
                        variant="destructive"
                        :disabled="deleting"
                        @click="confirmDestroy"
                    >
                        {{ deleting ? 'Eliminando…' : 'Eliminar financiera' }}
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
