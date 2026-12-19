import type { PartyFormValues } from '@/features/documents/types';
import type { Vendor, VendorInput } from './types';

/** A vendor as the shared party form shows it. Vendors carry no address. */
export function vendorToForm(vendor: Vendor): PartyFormValues {
    return {
        name: vendor.name,
        email: vendor.email,
        currency: vendor.currency,
        payment_terms_days: vendor.payment_terms_days,
        control_account_id: vendor.payable_account_id,
        address: {},
    };
}

export function formToVendor(values: PartyFormValues): VendorInput {
    return {
        name: values.name,
        email: values.email,
        currency: values.currency,
        payment_terms_days: values.payment_terms_days,
        payable_account_id: values.control_account_id,
    };
}
