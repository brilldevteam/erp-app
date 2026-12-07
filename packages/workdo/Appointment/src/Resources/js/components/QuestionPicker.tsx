import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { DragDropContext, Droppable, Draggable, DropResult } from '@hello-pangea/dnd';
import { Search, ChevronRight, ChevronsRight, ChevronsLeft, HelpCircle, ListChecks, GripVertical, X } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export interface Question {
    id: number;
    question_name: string;
    required_answer: boolean;
}

interface QuestionPickerProps {
    questions: Question[];
    value: (string | number)[];
    onChange: (value: number[]) => void;
}

export default function QuestionPicker({ questions, value, onChange }: QuestionPickerProps) {
    const { t } = useTranslation();
    const [leftSearch, setLeftSearch] = useState('');
    const [rightSearch, setRightSearch] = useState('');
    const [hoveredId, setHoveredId] = useState<number | null>(null);

    // normalize value to numbers for consistent comparison
    const selected_ids = value.map(Number);

    const available = questions.filter(q => !selected_ids.includes(q.id));
    const selected = selected_ids.map(id => questions.find(q => q.id === id)).filter(Boolean) as Question[];

    const filteredAvailable = available.filter(q =>
        q.question_name.toLowerCase().includes(leftSearch.toLowerCase())
    );
    const filteredSelected = selected.filter(q =>
        q.question_name.toLowerCase().includes(rightSearch.toLowerCase())
    );

    const addOne = (id: number) => { onChange([...selected_ids, id]); setHoveredId(null); };
    const removeOne = (id: number) => { onChange(selected_ids.filter(v => v !== id)); setHoveredId(null); };
    const addAll = () => onChange(questions.map(q => q.id));
    const removeAll = () => { onChange([]); setHoveredId(null); };

    const onDragEnd = (result: DropResult) => {
        if (!result.destination) return;
        if (result.source.index === result.destination.index) return;
        const reordered = Array.from(selected);
        const [moved] = reordered.splice(result.source.index, 1);
        reordered.splice(result.destination.index, 0, moved);
        onChange(reordered.map(q => q.id));
    };

    // Prevent page scroll during drag on the selected list
    const handleSelectedScroll = (e: React.WheelEvent<HTMLDivElement>) => {
        e.stopPropagation();
    };

    return (
        <div className="rounded-lg border">

            {/* Header */}
            <div className="grid grid-cols-2 border-b divide-x rtl:divide-x-reverse">
                <div className="!flex-row flex items-center justify-between px-3 py-2 bg-muted/40">
                    <span className="text-xs font-semibold text-muted-foreground">{t('Available')}</span>
                    <div className="!flex-row flex items-center gap-1">
                        <Badge variant="secondary" className="text-xs h-5 px-1.5">{available.length}</Badge>
                        <Button
                            type="button" variant="ghost" size="icon"
                            className="h-6 w-6 text-muted-foreground hover:text-primary"
                            onClick={addAll}
                            disabled={available.length === 0}
                            title={t('Add all')}
                        >
                            <ChevronsRight className="h-3.5 w-3.5 rtl:rotate-180" />
                        </Button>
                    </div>
                </div>
                <div className="!flex-row flex items-center justify-between px-3 py-2 bg-muted/40">
                    <div className="!flex-row flex items-center gap-1">
                        <Button
                            type="button" variant="ghost" size="icon"
                            className="h-6 w-6 text-muted-foreground hover:text-destructive"
                            onClick={removeAll}
                            disabled={selected.length === 0}
                            title={t('Remove all')}
                        >
                            <ChevronsLeft className="h-3.5 w-3.5 rtl:rotate-180" />
                        </Button>
                        <Badge variant="default" className="text-xs h-5 px-1.5">{selected.length}</Badge>
                    </div>
                    <div className="!flex-row flex items-center gap-1.5">
                        <span className="text-xs font-semibold text-muted-foreground">{t('Selected')}</span>
                    </div>
                </div>
            </div>

            {/* Search Row */}
            <div className="grid grid-cols-2 border-b divide-x rtl:divide-x-reverse">
                <div className="relative">
                    <Search className="absolute start-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-muted-foreground pointer-events-none" />
                    <Input
                        value={leftSearch}
                        onChange={e => setLeftSearch(e.target.value)}
                        placeholder={t('Search...')}
                        className="h-8 ps-8 border-0 rounded-none shadow-none focus-visible:ring-0 text-sm"
                    />
                </div>
                <div className="relative">
                    <Search className="absolute start-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-muted-foreground pointer-events-none" />
                    <Input
                        value={rightSearch}
                        onChange={e => setRightSearch(e.target.value)}
                        placeholder={t('Search...')}
                        className="h-8 ps-8 border-0 rounded-none shadow-none focus-visible:ring-0 text-sm"
                    />
                </div>
            </div>

            {/* Lists */}
            <div className="grid grid-cols-2 divide-x rtl:divide-x-reverse" style={{ height: '220px' }}>

                {/* Available list */}
                <div className="overflow-y-auto">
                    {filteredAvailable.length === 0 ? (
                        <div className="flex flex-col items-center justify-center h-full gap-2 p-4 text-center">
                            <HelpCircle className="h-7 w-7 text-muted-foreground/30" />
                            <p className="text-xs text-muted-foreground">
                                {leftSearch ? t('No results') : t('All questions are selected')}
                            </p>
                        </div>
                    ) : (
                        <div className="p-1 space-y-0.5">
                            {filteredAvailable.map(q => (
                                <div
                                    key={q.id}
                                    onClick={() => addOne(q.id)}
                                    onMouseEnter={() => setHoveredId(q.id)}
                                    onMouseLeave={() => setHoveredId(null)}
                                    className="flex items-center gap-2 px-3 py-2.5 rounded-md cursor-pointer transition-colors hover:bg-blue-50 dark:hover:bg-blue-950/30"
                                >
                                    <ChevronRight className={cn(
                                        'h-4 w-4 shrink-0 transition-colors rtl:rotate-180',
                                        hoveredId === q.id ? 'text-primary' : 'text-muted-foreground/30'
                                    )} />
                                    <p className="flex-1 text-sm leading-snug">
                                        {q.question_name}
                                        {q.required_answer && <span className="text-destructive font-semibold ml-1">*</span>}
                                    </p>
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {/* Selected list — draggable */}
                <DragDropContext onDragEnd={onDragEnd}>
                    <Droppable droppableId="selected-questions">
                        {(provided, snapshot) => (
                            <div
                                ref={provided.innerRef}
                                {...provided.droppableProps}
                                onWheel={handleSelectedScroll}
                                className={cn(
                                    'overflow-y-auto h-full transition-colors',
                                    snapshot.isDraggingOver && 'bg-muted/30'
                                )}
                                style={{ overscrollBehavior: 'contain' }}
                            >
                                {filteredSelected.length === 0 ? (
                                    <div className="flex flex-col items-center justify-center h-full gap-2 p-4 text-center">
                                        <ListChecks className="h-7 w-7 text-muted-foreground/30" />
                                        <p className="text-xs text-muted-foreground">
                                            {rightSearch ? t('No results') : t('Click any question to add')}
                                        </p>
                                    </div>
                                ) : (
                                    <div className="p-1 space-y-0.5">
                                        {filteredSelected.map((q, index) => (
                                            <Draggable key={q.id} draggableId={q.id.toString()} index={index}>
                                                {(dragProvided, dragSnapshot) => (
                                                    <div
                                                        ref={dragProvided.innerRef}
                                                        {...dragProvided.draggableProps}
                                                        onMouseEnter={() => setHoveredId(q.id)}
                                                        onMouseLeave={() => setHoveredId(null)}
                                                        className={cn(
                                                            'flex items-center gap-2 px-3 py-2.5 rounded-md transition-colors',
                                                            dragSnapshot.isDragging
                                                                ? 'bg-primary/10 border border-primary/20 shadow-sm'
                                                                : 'hover:bg-red-50 dark:hover:bg-red-950/30'
                                                        )}
                                                    >
                                                        <div
                                                            {...dragProvided.dragHandleProps}
                                                            className="shrink-0 cursor-grab active:cursor-grabbing"
                                                            title={t('Drag to reorder')}
                                                        >
                                                            <GripVertical className={cn(
                                                                'h-4 w-4 transition-colors',
                                                                dragSnapshot.isDragging
                                                                    ? 'text-primary'
                                                                    : 'text-muted-foreground/40 hover:text-muted-foreground'
                                                            )} />
                                                        </div>
                                                        <span className="shrink-0 text-xs text-muted-foreground/50 w-4 text-center">
                                                            {index + 1}
                                                        </span>
                                                        <p className="flex-1 text-sm leading-snug">
                                                            {q.question_name}
                                                            {q.required_answer && <span className="text-destructive font-semibold ml-1">*</span>}
                                                        </p>
                                                        <button
                                                            type="button"
                                                            onClick={(e) => { e.stopPropagation(); removeOne(q.id); }}
                                                            className={cn(
                                                                'shrink-0 rounded p-0.5 transition-colors',
                                                                hoveredId === q.id
                                                                    ? 'text-destructive hover:bg-destructive/10'
                                                                    : 'text-muted-foreground/30 hover:text-destructive hover:bg-destructive/10'
                                                            )}
                                                            title={t('Remove')}
                                                        >
                                                            <X className="h-3.5 w-3.5" />
                                                        </button>
                                                    </div>
                                                )}
                                            </Draggable>
                                        ))}
                                    </div>
                                )}
                                {provided.placeholder}
                            </div>
                        )}
                    </Droppable>
                </DragDropContext>

            </div>

            {/* Footer hint */}
            <div className="border-t px-3 py-2 bg-muted/20">
                <p className="text-[11px] text-muted-foreground/60">
                    <ChevronRight className="h-3 w-3 inline rtl:rotate-180" /> {t('Click to add')} &nbsp;·&nbsp;
                    <X className="h-3 w-3 inline" /> {t('Click to remove')} &nbsp;·&nbsp;
                    <ChevronsRight className="h-3 w-3 inline rtl:rotate-180" /> {t('Add all')} &nbsp;·&nbsp;
                    <ChevronsLeft className="h-3 w-3 inline rtl:rotate-180" /> {t('Remove all')} &nbsp;·&nbsp;
                    <GripVertical className="h-3 w-3 inline" /> {t('Drag to reorder')}
                </p>
            </div>

        </div>
    );
}
