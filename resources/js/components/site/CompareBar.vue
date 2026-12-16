<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { GitCompare, Trash2, X } from '@lucide/vue';
import { useCompareStore } from '@/stores/compare';
import Button from '@/components/ui/Button.vue';

const compare = useCompareStore();
</script>

<template>
    <div
        v-if="compare.count"
        class="bottom-offset animate-slide-up fixed left-1/2 z-40 w-[min(680px,calc(100vw-2rem))] -translate-x-1/2"
    >
        <div class="flex items-center gap-2 rounded-2xl border border-border bg-card/95 p-2 shadow-elegant backdrop-blur-md sm:gap-3 sm:p-3">
            <div class="hidden h-10 w-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary sm:grid">
                <GitCompare class="h-5 w-5" />
            </div>

            <div class="flex min-w-0 flex-1 items-center gap-1 sm:gap-2">
                <div
                    v-for="item in compare.items"
                    :key="item.id"
                    class="flex min-w-0 shrink items-center gap-1 rounded-full border border-border bg-background px-1.5 py-1 text-[10px] font-semibold text-secondary sm:gap-2 sm:px-3 sm:py-1.5 sm:text-xs"
                >
                    <img v-if="item.image" :src="item.image" alt="" class="h-5 w-5 shrink-0 rounded-full object-cover sm:h-6 sm:w-6" />
                    <span v-else class="grid h-6 w-6 place-items-center rounded-full bg-muted text-[9px] text-muted-foreground">
                        {{ item.title.slice(0, 1) }}
                    </span>
                    <span class="hidden max-w-24 truncate sm:inline">{{ item.title }}</span>
                    <button
                        type="button"
                        aria-label="Quitar"
                        class="shrink-0 text-muted-foreground hover:text-destructive"
                        @click="compare.remove(item.id)"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>

            <button type="button" aria-label="Limpiar comparador" class="grid h-7 w-7 shrink-0 place-items-center rounded-full text-muted-foreground hover:bg-accent hover:text-destructive sm:hidden" @click="compare.clear">
                <Trash2 class="h-3.5 w-3.5" />
            </button>
            <Button variant="ghost" size="sm" class="hidden sm:inline-flex" @click="compare.clear">
                Limpiar
            </Button>
            <Button
                as="a"
                :href="`/comparar?ids=${compare.ids.join(',')}`"
                variant="hero"
                size="pill"
                class="h-8 shrink-0 px-2.5 text-[11px] sm:h-10 sm:px-5 sm:text-sm"
                :disabled="compare.count < 2"
                :class="compare.count < 2 ? 'pointer-events-none opacity-50' : ''"
            >
                Comparar ({{ compare.count }})
            </Button>
        </div>
    </div>
</template>
