import type { RouteRecordRaw } from 'vue-router';

const id = (route: { params: Record<string, unknown> }) => ({ id: Number(route.params.id) });

export const purchasesRoutes: RouteRecordRaw[] = [
    { path: 'purchases/bills', name: 'bills', component: () => import('./BillsView.vue') },
    { path: 'purchases/bills/new', name: 'bill-new', component: () => import('./BillEditor.vue'), props: { id: null } },
    { path: 'purchases/bills/:id(\\d+)', name: 'bill', component: () => import('./BillView.vue'), props: id },
    { path: 'purchases/bills/:id(\\d+)/edit', name: 'bill-edit', component: () => import('./BillEditor.vue'), props: id },
    { path: 'purchases/expenses', name: 'expenses', component: () => import('./ExpensesView.vue') },
    { path: 'purchases/expenses/new', name: 'expense-new', component: () => import('./ExpenseEditor.vue') },
    { path: 'purchases/expenses/:id(\\d+)', name: 'expense', component: () => import('./ExpenseView.vue'), props: id },
    { path: 'purchases/vendors', name: 'vendors', component: () => import('./VendorsView.vue') },
    { path: 'purchases/vendors/:id(\\d+)', name: 'vendor', component: () => import('./VendorView.vue'), props: id },
];
