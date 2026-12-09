import type { AxiosStatic } from 'axios';

declare global {
    interface Window {
        axios: AxiosStatic;
    }
}

declare module '*.vue' {
    import type { DefineComponent } from 'vue';
    const component: DefineComponent;
    export default component;
}

declare module 'vuedraggable' {
    import type { DefineComponent } from 'vue';
    const draggable: DefineComponent<Record<string, unknown>, Record<string, unknown>, unknown>;
    export default draggable;
}
