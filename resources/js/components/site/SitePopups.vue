<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { BellRing, Download, MailCheck, Percent, X } from '@lucide/vue';
import Button from '@/components/ui/Button.vue';
import { useInstallPrompt } from '@/composables/useInstallPrompt';
import { toast } from 'vue-sonner';

const page = usePage<{
    auth: { user: { id: string; email_verified_at?: string | null } | null };
}>();

const installPrompt = useInstallPrompt();
const visible = ref(false);
const variant = ref<'verify' | 'app' | 'discounts' | null>(null);
const STORAGE_KEY = 'wecar:site-popup-shown';

const chooseVariant = (): 'verify' | 'app' | 'discounts' | null => {
    if (typeof window === 'undefined') return null;
    if (window.sessionStorage.getItem(STORAGE_KEY)) return null;

    const user = page.props.auth.user;

    if (user && !user.email_verified_at) return 'verify';

    const isMobile = window.matchMedia('(max-width: 767px)').matches;

    if (isMobile && !installPrompt.isStandalone.value && (installPrompt.canInstall.value || installPrompt.needsInstructions.value)) {
        return 'app';
    }

    return 'discounts';
};

const close = () => {
    visible.value = false;

    try {
        window.sessionStorage.setItem(STORAGE_KEY, '1');
    } catch {
        // Sin almacenamiento de sesión.
    }
};

const installApp = async () => {
    if (installPrompt.canInstall.value) {
        await installPrompt.install();
        close();
        return;
    }

    toast('Abre el menú del navegador y elige “Instalar app”.');
};

onMounted(() => {
    const next = chooseVariant();

    if (!next) return;

    variant.value = next;
    window.setTimeout(() => {
        visible.value = true;
    }, 3500);
});

const title = computed(() => {
    if (variant.value === 'verify') return 'Verifica tu correo electrónico';
    if (variant.value === 'app') return 'Lleva WeCar contigo';
    return 'Descuentos en WeCar';
});
</script>

<template>
    <Teleport to="body">
        <div
            v-if="visible && variant"
            class="fixed inset-0 z-[70] grid place-items-center bg-secondary/60 p-4 backdrop-blur-sm"
            @click.self="close"
        >
            <div class="relative w-full max-w-sm rounded-3xl border border-border bg-card p-6 text-center shadow-elegant">
                <button
                    type="button"
                    aria-label="Cerrar"
                    class="absolute right-4 top-4 grid h-8 w-8 place-items-center rounded-full text-muted-foreground hover:bg-accent"
                    @click="close"
                >
                    <X class="h-4 w-4" />
                </button>

                <span class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-accent text-primary">
                    <MailCheck v-if="variant === 'verify'" class="h-6 w-6" />
                    <Download v-else-if="variant === 'app'" class="h-6 w-6" />
                    <Percent v-else class="h-6 w-6" />
                </span>

                <h2 class="mt-4 text-lg font-black text-secondary">{{ title }}</h2>

                <template v-if="variant === 'verify'">
                    <p class="mt-2 text-sm text-muted-foreground">
                        Confirma tu correo para proteger tu cuenta y seguir publicando o financiando sin límites.
                    </p>
                    <div class="mt-5 grid gap-2">
                        <Button as="a" href="/email/verify" variant="hero" class="w-full rounded-full" @click="close">Verificar ahora</Button>
                        <button type="button" class="text-xs font-semibold text-muted-foreground hover:underline" @click="close">Más tarde</button>
                    </div>
                </template>

                <template v-else-if="variant === 'app'">
                    <p class="mt-2 text-sm text-muted-foreground">
                        Instala la app para recibir notificaciones y buscar autos más rápido.
                    </p>
                    <div class="mt-5 grid gap-2">
                        <Button v-if="installPrompt.canInstall.value" variant="hero" class="w-full gap-2 rounded-full" @click="installApp">
                            <BellRing class="h-4 w-4" /> Descargar app
                        </Button>
                        <p v-else class="rounded-xl bg-muted px-3 py-2 text-xs font-medium leading-relaxed text-secondary">
                            {{ installPrompt.instructions.value }}
                        </p>
                        <button type="button" class="text-xs font-semibold text-muted-foreground hover:underline" @click="close">Más tarde</button>
                    </div>
                </template>

                <template v-else>
                    <p class="mt-2 text-sm text-muted-foreground">
                        Aprovecha descuentos en membresías y tokens para buscar en más plataformas y financiar tu próximo auto.
                    </p>
                    <div class="mt-5 grid gap-2">
                        <Link href="/panel/membresia" class="inline-flex h-10 w-full items-center justify-center rounded-full bg-gradient-primary text-sm font-bold text-primary-foreground shadow-soft" @click="close">
                            Ver planes
                        </Link>
                        <button type="button" class="text-xs font-semibold text-muted-foreground hover:underline" @click="close">Más tarde</button>
                    </div>
                </template>
            </div>
        </div>
    </Teleport>
</template>
