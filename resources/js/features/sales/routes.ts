import type { RouteRecordRaw } from 'vue-router';

const id = (route: { params: Record<string, unknown> }) => ({ id: Number(route.params.id) });

export const salesRoutes: RouteRecordRaw[] = [
    { path: 'sales/invoices', name: 'invoices', component: () => import('./InvoicesView.vue') },
    { path: 'sales/invoices/new', name: 'invoice-new', component: () => import('./InvoiceEditor.vue'), props: { id: null } },
    { path: 'sales/invoices/:id(\\d+)', name: 'invoice', component: () => import('./InvoiceView.vue'), props: id },
    { path: 'sales/invoices/:id(\\d+)/edit', name: 'invoice-edit', component: () => import('./InvoiceEditor.vue'), props: id },
    { path: 'sales/credit-notes', name: 'credit-notes', component: () => import('./CreditNotesView.vue') },
    { path: 'sales/credit-notes/new', name: 'credit-note-new', component: () => import('./CreditNoteEditor.vue'), props: { id: null } },
    { path: 'sales/credit-notes/:id(\\d+)', name: 'credit-note', component: () => import('./CreditNoteView.vue'), props: id },
    { path: 'sales/credit-notes/:id(\\d+)/edit', name: 'credit-note-edit', component: () => import('./CreditNoteEditor.vue'), props: id },
    { path: 'sales/customers', name: 'customers', component: () => import('./CustomersView.vue') },
    { path: 'sales/customers/:id(\\d+)', name: 'customer', component: () => import('./CustomerView.vue'), props: id },
];
