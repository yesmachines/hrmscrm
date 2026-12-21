import { Calendar, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type MonthPickerProps = {
    id?: string;
    name?: string;
    value?: string;
    defaultValue?: string;
    onChange?: (value: string) => void;
    placeholder?: string;
    required?: boolean;
    disabled?: boolean;
    clearable?: boolean;
    className?: string;
};

const SHORT_MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'May',
    'Jun',
    'Jul',
    'Aug',
    'Sep',
    'Oct',
    'Nov',
    'Dec',
] as const;

const LONG_MONTHS = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
] as const;

function parseYearMonth(value: string): { year: number; month: number } | null {
    const match = value.match(/^(\d{4})-(\d{2})/);

    if (!match) {
        return null;
    }

    const year = Number(match[1]);
    const month = Number(match[2]);

    if (!Number.isInteger(year) || month < 1 || month > 12) {
        return null;
    }

    return { year, month };
}

function formatYearMonthLabel(value: string): string {
    const parsed = parseYearMonth(value);

    if (!parsed) {
        return '';
    }

    return `${LONG_MONTHS[parsed.month - 1]} ${parsed.year}`;
}

export function MonthPicker({
    id,
    name,
    value,
    defaultValue = '',
    onChange,
    placeholder = 'Select month',
    required = false,
    disabled = false,
    clearable = false,
    className,
}: MonthPickerProps) {
    const containerRef = useRef<HTMLDivElement>(null);
    const inputRef = useRef<HTMLInputElement>(null);
    const [internalValue, setInternalValue] = useState(defaultValue);
    const currentValue = value ?? internalValue;
    const parsedValue = parseYearMonth(currentValue);

    const now = new Date();
    const currentCalendarYear = now.getFullYear();
    const currentCalendarMonth = now.getMonth() + 1;

    const [open, setOpen] = useState(false);
    const [viewYear, setViewYear] = useState(
        parsedValue?.year ?? currentCalendarYear,
    );

    useEffect(() => {
        inputRef.current?.setCustomValidity(
            required && !currentValue ? 'Select a month.' : '',
        );
    }, [required, currentValue]);

    useEffect(() => {
        if (!open) {
            return;
        }

        const handlePointerDown = (event: MouseEvent) => {
            if (!containerRef.current?.contains(event.target as Node)) {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', handlePointerDown);

        return () => {
            document.removeEventListener('mousedown', handlePointerDown);
        };
    }, [open]);

    const openPicker = () => {
        if (disabled) {
            return;
        }

        setViewYear(parsedValue?.year ?? currentCalendarYear);
        setOpen(true);
    };

    const togglePicker = () => {
        if (open) {
            setOpen(false);
        } else {
            openPicker();
        }
    };

    const selectValue = (nextValue: string) => {
        if (value === undefined) {
            setInternalValue(nextValue);
        }

        setOpen(false);
        onChange?.(nextValue);
    };

    const selectThisMonth = () => {
        const formatted = `${currentCalendarYear}-${String(currentCalendarMonth).padStart(2, '0')}`;
        selectValue(formatted);
    };

    const displayLabel = formatYearMonthLabel(currentValue);

    return (
        <div ref={containerRef} className={cn('relative w-44', className)}>
            {name && (
                <input
                    disabled={disabled}
                    name={name}
                    type="hidden"
                    value={currentValue}
                />
            )}

            <Input
                ref={inputRef}
                id={id}
                aria-expanded={open}
                aria-haspopup="dialog"
                autoComplete="off"
                className="cursor-pointer pr-9 caret-transparent select-none"
                disabled={disabled}
                inputMode="none"
                onChange={() => {}}
                onClick={togglePicker}
                onKeyDown={(event) => {
                    if (
                        event.key === 'Enter' ||
                        event.key === ' ' ||
                        event.key === 'ArrowDown'
                    ) {
                        event.preventDefault();
                        openPicker();
                    } else if (event.key === 'Escape' && open) {
                        event.preventDefault();
                        event.stopPropagation();
                        setOpen(false);
                    } else if (
                        clearable &&
                        (event.key === 'Backspace' || event.key === 'Delete')
                    ) {
                        event.preventDefault();
                        selectValue('');
                    } else if (
                        event.key.length === 1 &&
                        !event.ctrlKey &&
                        !event.metaKey
                    ) {
                        event.preventDefault();
                    }
                }}
                placeholder={placeholder}
                required={required}
                size={14}
                type="text"
                value={displayLabel}
            />

            <button
                aria-label="Choose month"
                className="absolute inset-y-0 right-0 flex items-center px-2.5 text-muted-foreground hover:text-foreground disabled:pointer-events-none disabled:opacity-50"
                disabled={disabled}
                onClick={togglePicker}
                tabIndex={-1}
                type="button"
            >
                <Calendar className="size-4" />
            </button>

            {open && !disabled && (
                <div
                    aria-label="Choose month and year"
                    className="absolute top-full left-0 z-50 mt-1.5 w-64 rounded-lg border bg-popover p-3 text-popover-foreground shadow-lg"
                    onClick={(event) => event.preventDefault()}
                    role="dialog"
                >
                    <div className="mb-2.5 flex items-center justify-between gap-2">
                        <Button
                            aria-label="Previous year"
                            className="size-7"
                            onClick={() => setViewYear((y) => y - 1)}
                            size="icon"
                            type="button"
                            variant="ghost"
                        >
                            <ChevronLeft className="size-4" />
                        </Button>
                        <span className="text-sm font-semibold tabular-nums">
                            {viewYear}
                        </span>
                        <Button
                            aria-label="Next year"
                            className="size-7"
                            onClick={() => setViewYear((y) => y + 1)}
                            size="icon"
                            type="button"
                            variant="ghost"
                        >
                            <ChevronRight className="size-4" />
                        </Button>
                    </div>

                    <div className="grid grid-cols-4 gap-1.5">
                        {SHORT_MONTHS.map((label, index) => {
                            const monthNum = index + 1;
                            const isSelected =
                                parsedValue?.year === viewYear &&
                                parsedValue.month === monthNum;
                            const isCurrent =
                                currentCalendarYear === viewYear &&
                                currentCalendarMonth === monthNum;
                            const nextValue = `${viewYear}-${String(monthNum).padStart(2, '0')}`;

                            return (
                                <button
                                    key={label}
                                    aria-pressed={isSelected}
                                    className={cn(
                                        'rounded-md py-1.5 text-center text-xs font-medium transition-colors',
                                        isSelected
                                            ? 'bg-primary text-primary-foreground shadow-xs'
                                            : isCurrent
                                              ? 'border border-border bg-accent/40 text-foreground hover:bg-accent'
                                              : 'text-foreground hover:bg-accent hover:text-accent-foreground',
                                    )}
                                    onClick={() => selectValue(nextValue)}
                                    type="button"
                                >
                                    {label}
                                </button>
                            );
                        })}
                    </div>

                    <div className="mt-2.5 flex items-center justify-between border-t pt-2 text-xs">
                        {clearable ? (
                            <button
                                className="font-medium text-primary hover:underline"
                                onClick={() => selectValue('')}
                                type="button"
                            >
                                Clear
                            </button>
                        ) : (
                            <span />
                        )}
                        <button
                            className="font-medium text-primary hover:underline"
                            onClick={selectThisMonth}
                            type="button"
                        >
                            This month
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
