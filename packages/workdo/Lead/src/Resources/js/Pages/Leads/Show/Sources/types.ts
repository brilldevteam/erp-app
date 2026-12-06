export interface CreateSourceProps {
    leadId: number;
    onSuccess: () => void;
    availableSources: { value: string; label: string }[];
}

export interface SourceFormProps {
    leadId: number;
    availableSources: { value: string; label: string }[];
    onSuccess: () => void;
}
