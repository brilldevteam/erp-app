export interface CreateClientProps {
    dealId: number;
    onSuccess: () => void;
    availableClients: { value: string; label: string }[];
}

export interface ClientFormProps {
    dealId: number;
    availableClients: { value: string; label: string }[];
    onSuccess: () => void;
}
