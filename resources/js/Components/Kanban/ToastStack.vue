<script setup lang="ts">
import type { Component } from 'vue';
import { AlertTriangle, CheckCircle2, Info, X, XCircle } from 'lucide-vue-next';
import { useKanbanStore } from '@/stores/useKanbanStore';
import { useI18n } from '@/i18n';
import type { ToastType } from '@/types/kanban';

const store = useKanbanStore();
const { t } = useI18n();

interface ToastStyle {
    wrap: string;
    bar: string;
    icon: Component;
    iconColor: string;
}

const styleMap: Record<ToastType, ToastStyle> = {
    success: {
        wrap: 'border-emerald-300 bg-white text-slate-900',
        bar: 'bg-emerald-600',
        icon: CheckCircle2,
        iconColor: 'text-emerald-600',
    },
    error: {
        wrap: 'border-red-300 bg-white text-slate-900',
        bar: 'bg-red-600',
        icon: XCircle,
        iconColor: 'text-red-600',
    },
    warning: {
        wrap: 'border-amber-300 bg-white text-slate-900',
        bar: 'bg-amber-500',
        icon: AlertTriangle,
        iconColor: 'text-amber-600',
    },
    info: {
        wrap: 'border-blue-300 bg-white text-slate-900',
        bar: 'bg-workbench-ink',
        icon: Info,
        iconColor: 'text-workbench-ink',
    },
};

const getStyle = (type: ToastType): ToastStyle => styleMap[type] ?? styleMap.info;
</script>

<template>
    <div
        aria-live="polite"
        class="pointer-events-none fixed top-16 right-4 z-50 flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-2"
    >
        <TransitionGroup
            enter-active-class="transition-all duration-200 ease-out"
            enter-from-class="translate-y-2 opacity-0"
            enter-to-class="translate-y-0 opacity-100"
            leave-active-class="transition-all duration-150 ease-in"
            leave-from-class="translate-y-0 opacity-100"
            leave-to-class="translate-x-4 opacity-0"
        >
            <div
                v-for="toast in store.toasts"
                :key="toast.id"
                class="pointer-events-auto relative overflow-hidden rounded-lg border shadow-md"
                :class="getStyle(toast.type).wrap"
            >
                <div class="absolute top-0 bottom-0 left-0 w-1" :class="getStyle(toast.type).bar"></div>
                <div class="flex items-start gap-2.5 py-2.5 pr-2.5 pl-3.5">
                    <component
                        :is="getStyle(toast.type).icon"
                        class="mt-0.5 h-4 w-4 shrink-0"
                        :class="getStyle(toast.type).iconColor"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold text-slate-900">{{ toast.title }}</p>
                        <p class="mt-0.5 text-xs leading-snug text-slate-600">{{ toast.message }}</p>
                    </div>
                    <button
                        type="button"
                        @click="store.dismissToast(toast.id)"
                        class="shrink-0 cursor-pointer rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
                        :aria-label="t('toast.dismissAria')"
                    >
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>
        </TransitionGroup>
    </div>
</template>
