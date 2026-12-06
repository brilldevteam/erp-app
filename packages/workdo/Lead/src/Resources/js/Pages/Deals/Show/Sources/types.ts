export interface CreateSourceProps {
    dealId: number;
    onSuccess: () => void;
    availableSources: { value: string; label: string }[];
}

export interface SourceFormProps {
    dealId: number;
    availableSources: { value: string; label: string }[];
    onSuccess: () => void;
}
