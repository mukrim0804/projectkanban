import { computed, ref } from 'vue';
import type { Column, IssuePriority, IssueType, Locale } from '@/types/kanban';
import en from './en';
import id from './id';

const SUPPORTED_LOCALES: readonly Locale[] = ['id', 'en'];
const SHARED_COOKIE_NAME = 'mukrim_lang';
const SHARED_ROOT_DOMAIN = 'mukrim.my.id';
const COOKIE_MAX_AGE = 31536000; // 1 year

type MessageTree = {
    readonly [key: string]: string | MessageTree;
};

const messages: Record<Locale, MessageTree> = { id, en };
const locale = ref<Locale>('id');

export const normalizeLocale = (value: unknown): Locale | null => {
    const normalized = String(value ?? '').trim().toLowerCase();
    return SUPPORTED_LOCALES.includes(normalized as Locale) ? (normalized as Locale) : null;
};

export const readSharedCookie = (): Locale | null => {
    if (typeof document === 'undefined') return null;
    const prefix = `${SHARED_COOKIE_NAME}=`;
    const parts = document.cookie ? document.cookie.split(';') : [];
    for (const part of parts) {
        const trimmed = part.trim();
        if (trimmed.startsWith(prefix)) {
            return normalizeLocale(decodeURIComponent(trimmed.slice(prefix.length)));
        }
    }
    return null;
};

export const readQueryLocale = (): Locale | null => {
    if (typeof window === 'undefined') return null;
    try {
        const params = new URLSearchParams(window.location.search);
        return normalizeLocale(params.get('lang'));
    } catch {
        return null;
    }
};

export const getSharedCookieDomain = (): string | null => {
    if (typeof window === 'undefined') return null;
    const host = window.location.hostname.toLowerCase();
    if (host === SHARED_ROOT_DOMAIN || host.endsWith(`.${SHARED_ROOT_DOMAIN}`)) {
        return `.${SHARED_ROOT_DOMAIN}`;
    }
    return null;
};

export const writeSharedLocaleCookie = (nextLocale: string): void => {
    if (typeof document === 'undefined') return;
    const resolved = normalizeLocale(nextLocale) ?? 'id';
    const domain = getSharedCookieDomain();
    const parts = [
        `${SHARED_COOKIE_NAME}=${resolved}`,
        'path=/',
        `max-age=${COOKIE_MAX_AGE}`,
        'SameSite=Lax',
    ];
    if (domain) {
        parts.push(`domain=${domain}`);
    }
    if (typeof window !== 'undefined' && window.location.protocol === 'https:') {
        parts.push('Secure');
    }
    document.cookie = parts.join('; ');
};

export const stripLangQueryParam = (): void => {
    if (typeof window === 'undefined' || !window.history?.replaceState) return;
    try {
        const url = new URL(window.location.href);
        if (url.searchParams.has('lang')) {
            url.searchParams.delete('lang');
            const query = url.searchParams.toString();
            const cleanUrl = `${url.pathname}${query ? `?${query}` : ''}${url.hash}`;
            window.history.replaceState(window.history.state, '', cleanUrl);
        }
    } catch {
        // Ignore invalid URL environments
    }
};

const syncHtmlLang = (code: Locale): void => {
    if (typeof document !== 'undefined' && document.documentElement) {
        document.documentElement.lang = code;
    }
};

export const initLocale = (serverLocale: unknown = null): Locale => {
    const queryLocale = readQueryLocale();
    const cookieLocale = readSharedCookie();
    const inertiaLocale = normalizeLocale(serverLocale);

    const resolved: Locale = queryLocale ?? cookieLocale ?? inertiaLocale ?? 'id';
    locale.value = resolved;
    syncHtmlLang(resolved);

    if (queryLocale) {
        writeSharedLocaleCookie(resolved);
    }

    return resolved;
};

export const setLocale = (nextLocale: string, { syncServer = true }: { syncServer?: boolean } = {}): Locale => {
    const resolved: Locale = normalizeLocale(nextLocale) ?? 'id';
    locale.value = resolved;
    syncHtmlLang(resolved);
    writeSharedLocaleCookie(resolved);
    stripLangQueryParam();

    if (syncServer && typeof fetch === 'function') {
        fetch(`/lang/${resolved}`, {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        }).catch(() => {});
    }

    return resolved;
};

export const toggleLocale = (): Locale => setLocale(locale.value === 'id' ? 'en' : 'id');

const lookup = (dict: MessageTree, key: string): string | MessageTree | undefined => {
    const segments = String(key).split('.');
    let cursor: string | MessageTree = dict;
    for (const seg of segments) {
        if (typeof cursor === 'object' && cursor !== null && Object.prototype.hasOwnProperty.call(cursor, seg)) {
            cursor = cursor[seg];
        } else {
            return undefined;
        }
    }
    return cursor;
};

export const t = (key: string, params: Record<string, string | number> = {}): string => {
    let value = lookup(messages[locale.value], key);
    if (value === undefined) {
        value = lookup(messages.id, key);
    }
    if (typeof value !== 'string') {
        return key;
    }
    return value.replace(/\{(\w+)\}/g, (_, token: string) =>
        Object.prototype.hasOwnProperty.call(params, token) ? String(params[token]) : `{${token}}`
    );
};

export const columnName = (column: Pick<Column, 'slug' | 'name'> | string | null | undefined): string => {
    if (!column) return '';
    if (typeof column === 'string') {
        const key = `columns.${column}`;
        const translated = t(key);
        return translated === key ? column : translated;
    }
    const slug = column.slug || '';
    const key = `columns.${slug}`;
    const translated = t(key);
    return translated === key ? column.name || slug : translated;
};

export const typeLabel = (type: IssueType | string): string => {
    const key = `types.${type}`;
    const translated = t(key);
    return translated === key ? type : translated;
};

export const priorityLabel = (priority: IssuePriority | string): string => {
    const key = `priorities.${priority}`;
    const translated = t(key);
    return translated === key ? priority : translated;
};

export const useI18n = () => ({
    locale,
    isEn: computed(() => locale.value === 'en'),
    isId: computed(() => locale.value === 'id'),
    t,
    setLocale,
    toggleLocale,
    columnName,
    typeLabel,
    priorityLabel,
});

export { locale };
