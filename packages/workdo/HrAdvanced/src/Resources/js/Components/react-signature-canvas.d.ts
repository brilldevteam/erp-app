// react-signature-canvas v1 ships without types. Only the parts the HR Advanced forms use are declared.
declare module 'react-signature-canvas' {
    import type { Component, CanvasHTMLAttributes } from 'react';

    export interface SignatureCanvasProps {
        canvasProps?: CanvasHTMLAttributes<HTMLCanvasElement>;
        penColor?: string;
        minWidth?: number;
        maxWidth?: number;
        onBegin?: () => void;
        onEnd?: () => void;
        clearOnResize?: boolean;
    }

    export default class SignatureCanvas extends Component<SignatureCanvasProps> {
        clear(): void;
        isEmpty(): boolean;
        toDataURL(type?: string, encoderOptions?: number): string;
        toData(): unknown[];
        fromData(data: unknown[]): void;
        getCanvas(): HTMLCanvasElement;
    }
}
