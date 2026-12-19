import type { RouteRecordRaw } from 'vue-router';

export const journalRoutes: RouteRecordRaw[] = [
    {
        path: 'journal',
        name: 'journal',
        component: () => import('./JournalListView.vue'),
    },
    {
        path: 'journal/new',
        name: 'journal-new',
        component: () => import('./JournalEntryEditor.vue'),
        props: { id: null },
    },
    {
        path: 'journal/:id(\\d+)',
        name: 'journal-entry',
        component: () => import('./JournalEntryView.vue'),
        props: (route) => ({ id: Number(route.params.id) }),
    },
    {
        path: 'journal/:id(\\d+)/edit',
        name: 'journal-edit',
        component: () => import('./JournalEntryEditor.vue'),
        props: (route) => ({ id: Number(route.params.id) }),
    },
];
