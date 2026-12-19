import type { PartyFormValues } from '@/features/documents/types';
import type { Customer, CustomerInput } from './types';

/** A customer as the shared party form shows it. */
export function customerToForm(customer: Customer): PartyFormValues {
    const address: Record<string, string> = {};
    for (const [field, value] of Object.entries(customer.billing_address ?? {})) {
        if (typeof value === 'string') {
            address[field] = value;
        }
    }

    return {
        name: customer.name,
        email: customer.email,
        currency: customer.currency,
        payment_terms_days: customer.payment_terms_days,
        control_account_id: customer.receivable_account_id,
        address,
    };
}

export function formToCustomer(values: PartyFormValues): CustomerInput {
    return {
        name: values.name,
        email: values.email,
        currency: values.currency,
        payment_terms_days: values.payment_terms_days,
        receivable_account_id: values.control_account_id,
        billing_address: Object.keys(values.address).length === 0 ? null : values.address,
    };
}
