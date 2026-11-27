export type PaymentMethod = 'cash' | 'card' | 'gcash' | 'bank_transfer';

export const paymentMethodLabels: Record<PaymentMethod, string> = {
    cash: 'Cash',
    card: 'Card',
    gcash: 'GCash',
    bank_transfer: 'Bank transfer',
};

export interface FolioTotals {
    charges: number;
    payments: number;
    balance: number;
}
