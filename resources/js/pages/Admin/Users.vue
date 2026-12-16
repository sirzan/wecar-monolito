<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { Trash2 } from '@lucide/vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import Pagination from '@/components/site/Pagination.vue';
import Button from '@/components/ui/Button.vue';
import Input from '@/components/ui/Input.vue';

defineOptions({ layout: AdminLayout });

interface AdminUser {
    id: string;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    roles: string[];
    cars_count: number;
    agencies_owned_count: number;
    has_active_membership: boolean;
    created_at: string | null;
}

const props = defineProps<{
    users: { data: AdminUser[]; current_page: number; last_page: number; total: number };
    filters: Record<string, string>;
    roles: string[];
    activeSuperadminsCount?: number;
}>();

const page = usePage<{ auth: { user: { id: string; roles: string[] } } }>();
const canManage = computed(() => page.props.auth.user.roles.includes('superadmin'));

const state = reactive<Record<string, { roles: string[]; is_active: boolean }>>({});

watch(
    () => props.users.data,
    (list) => {
        for (const key of Object.keys(state)) {
            delete state[key];
        }
        for (const user of list) {
            state[user.id] = { roles: [...user.roles], is_active: user.is_active };
        }
    },
    { immediate: true },
);

const isLastActiveSuperadmin = (user: AdminUser): boolean =>
    (props.activeSuperadminsCount ?? 0) <= 1 && user.is_active && user.roles.includes('superadmin');

const q = ref(props.filters.q ?? '');
const role = ref(props.filters.role ?? '');

const applyFilters = () => {
    const params: Record<string, string> = {};
    if (q.value) params.q = q.value;
    if (role.value) params.role = role.value;
    router.get('/admin/usuarios', params, { preserveState: true, preserveScroll: true, replace: true });
};

const toggleRole = (userId: string, roleName: string) => {
    const entry = state[userId];
    if (!entry) return;
    entry.roles = entry.roles.includes(roleName)
        ? entry.roles.filter((item) => item !== roleName)
        : [...entry.roles, roleName];
};

const save = (user: AdminUser) => {
    const entry = state[user.id];
    if (!entry) return;

    router.patch(`/admin/usuarios/${user.id}`, entry, {
        preserveScroll: true,
        onError: (errors) => {
            const first = Object.values(errors)[0];
            toast.error(first || 'No se pudo actualizar el usuario.');
        },
    });
};

const userToDelete = ref<AdminUser | null>(null);
const membershipConfirmed = ref(false);
const agencyConfirmed = ref(false);
const deleting = ref(false);

const askDelete = (user: AdminUser) => {
    if (!canManage.value || isLastActiveSuperadmin(user)) return;
    userToDelete.value = user;
    membershipConfirmed.value = false;
    agencyConfirmed.value = false;
};

const confirmDelete = () => {
    if (!userToDelete.value) return;
    if (userToDelete.value.has_active_membership && !membershipConfirmed.value) return;
    if (userToDelete.value.agencies_owned_count > 0 && !agencyConfirmed.value) return;

    deleting.value = true;
    router.delete(`/admin/usuarios/${userToDelete.value.id}`, {
        data: {
            confirm_membership: userToDelete.value.has_active_membership,
            confirm_agency: userToDelete.value.agencies_owned_count > 0,
        },
        preserveScroll: true,
        onError: (errors) => {
            const first = Object.values(errors)[0];
            toast.error(first || 'No se pudo eliminar el usuario.');
        },
        onSuccess: () => {
            userToDelete.value = null;
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};
</script>

<template>
    <div class="mx-auto max-w-[1400px]">
        <h1 class="text-3xl font-semibold tracking-tight">Usuarios</h1>
        <p class="mt-1 text-sm text-muted-foreground">{{ users.total }} usuarios registrados.</p>

        <div class="mt-6 grid gap-3 rounded-2xl border border-border bg-card/50 p-4 md:grid-cols-[1fr_180px_auto]">
            <Input v-model="q" placeholder="Buscar por nombre o correo…" @keyup.enter="applyFilters" />
            <select v-model="role" class="h-11 rounded-xl border border-input bg-background px-3 text-sm" @change="applyFilters">
                <option value="">Todos los roles</option>
                <option v-for="item in roles" :key="item" :value="item">{{ item }}</option>
            </select>
            <Button @click="applyFilters">Filtrar</Button>
        </div>

        <div class="mt-6 overflow-x-auto rounded-2xl border border-border bg-card/50">
            <table class="w-full min-w-[800px] text-sm">
                <thead class="border-b border-border text-left text-xs uppercase tracking-wide text-muted-foreground">
                    <tr>
                        <th class="p-4">Usuario</th>
                        <th class="p-4">Roles admin</th>
                        <th class="p-4">Estado</th>
                        <th class="p-4">Registro</th>
                        <th class="p-4 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="user in users.data" :key="user.id">
                        <td class="p-4">
                            <p class="font-medium">{{ user.name }}</p>
                            <p class="text-xs text-muted-foreground">{{ user.email }}</p>
                            <p v-if="user.phone" class="text-xs text-muted-foreground">{{ user.phone }}</p>
                        </td>
                        <td class="p-4">
                            <div v-if="state[user.id]" class="flex flex-wrap gap-2">
                                <label v-for="roleName in roles" :key="roleName" class="inline-flex items-center gap-1.5 rounded-full border border-border px-2 py-1 text-[11px]">
                                    <input
                                        type="checkbox"
                                        :checked="state[user.id].roles.includes(roleName)"
                                        :disabled="!canManage || user.id === page.props.auth.user.id || (roleName === 'superadmin' && isLastActiveSuperadmin(user))"
                                        @change="toggleRole(user.id, roleName)"
                                    />
                                    {{ roleName }}
                                </label>
                                <span v-if="!state[user.id].roles.length" class="text-xs text-muted-foreground">Sin rol admin</span>
                            </div>
                        </td>
                        <td class="p-4">
                            <label v-if="state[user.id]" class="inline-flex items-center gap-2 text-xs">
                                <input
                                    v-model="state[user.id].is_active"
                                    type="checkbox"
                                    :disabled="!canManage || user.id === page.props.auth.user.id || isLastActiveSuperadmin(user)"
                                />
                                {{ state[user.id].is_active ? 'Activo' : 'Inactivo' }}
                            </label>
                        </td>
                        <td class="p-4 text-xs text-muted-foreground">
                            {{ user.created_at ? new Date(user.created_at).toLocaleDateString('es-MX') : '—' }}
                        </td>
                        <td class="p-4 text-right">
                            <div v-if="canManage && user.id !== page.props.auth.user.id" class="flex justify-end gap-2">
                                <Button size="sm" @click="save(user)">Guardar</Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="text-destructive"
                                    aria-label="Eliminar usuario"
                                    :disabled="isLastActiveSuperadmin(user)"
                                    :title="isLastActiveSuperadmin(user) ? 'No se puede eliminar al último superadmin activo' : 'Eliminar usuario'"
                                    @click="askDelete(user)"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </Button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!users.data.length">
                        <td colspan="5" class="p-8 text-center text-muted-foreground">Sin resultados.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <Pagination :current-page="users.current_page" :last-page="users.last_page" base-path="/admin/usuarios" :base-query="filters" />


        <div
            v-if="userToDelete"
            class="fixed inset-0 z-50 grid place-items-center bg-secondary/60 p-4 backdrop-blur-sm"
            @click.self="userToDelete = null"
        >
            <div class="w-full max-w-md rounded-3xl border border-border bg-card p-6 shadow-elegant">
                <h2 class="text-lg font-black text-secondary">Eliminar usuario</h2>
                <p class="mt-2 text-sm text-muted-foreground">
                    Se eliminará <strong class="text-secondary">{{ userToDelete.name }}</strong>
                    ({{ userToDelete.email }})
                    <template v-if="userToDelete.cars_count > 0">
                        junto con <strong>{{ userToDelete.cars_count }}</strong> {{ userToDelete.cars_count === 1 ? 'auto publicado' : 'autos publicados' }}
                    </template>
                    . Esta acción no se puede deshacer.
                </p>

                <div v-if="userToDelete.has_active_membership" class="mt-4 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900">
                    <p class="font-bold">Este usuario tiene una membresía activa.</p>
                    <p class="mt-1">Al eliminarlo, la membresía y sus beneficios se cancelarán de inmediato.</p>
                    <label class="mt-3 flex items-start gap-2 font-semibold">
                        <input v-model="membershipConfirmed" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-amber-400" />
                        Confirmo que deseo eliminar al usuario aunque tenga una membresía activa.
                    </label>
                </div>

                <div v-if="userToDelete.agencies_owned_count > 0" class="mt-4 rounded-2xl border border-rose-300 bg-rose-50 p-4 text-xs text-rose-900">
                    <p class="font-bold">Este usuario es propietario de {{ userToDelete.agencies_owned_count }} agencia(s).</p>
                    <p class="mt-1">Al eliminarlo, también se eliminará la agencia asociada y sus vínculos de equipo.</p>
                    <label class="mt-3 flex items-start gap-2 font-semibold">
                        <input v-model="agencyConfirmed" type="checkbox" class="mt-0.5 h-4 w-4 rounded border-rose-400" />
                        Confirmo que deseo eliminar al usuario junto con su agencia.
                    </label>
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <Button variant="outline" @click="userToDelete = null">Cancelar</Button>
                    <Button
                        variant="destructive"
                        :disabled="
                            deleting
                            || (userToDelete.has_active_membership && !membershipConfirmed)
                            || (userToDelete.agencies_owned_count > 0 && !agencyConfirmed)
                        "
                        @click="confirmDelete"
                    >
                        {{ deleting ? 'Eliminando…' : 'Eliminar usuario' }}
                    </Button>
                </div>
            </div>
        </div>
    </div>
</template>
