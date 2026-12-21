import { Check, ChevronDown, X } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

interface Props {
    options: { value: string; label: string; disabled?: boolean }[];
    value?: string;
    defaultValue?: string;
    onChange?: (value: string) => void;
    id?: string;
    name?: string;
    placeholder?: string;
    noMatchesMessage?: string;
    label?: string;
    required?: boolean;
    disabled?: boolean;
    className?: string;
}

export default function EmployeeCombobox({
    options,
    value,
    defaultValue = '',
    onChange,
    id,
    name,
    placeholder = 'Search and select an employee...',
    label = 'Employee',
    noMatchesMessage = 'No matching employees.',
    required = false,
    disabled = false,
    className,
}: Props) {
    const listId = useId();
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLDivElement>(null);
    const [localValue, setLocalValue] = useState(defaultValue);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [highlighted, setHighlighted] = useState(0);
    const selected = value ?? localValue;
    const selectedLabel =
        options.find((option) => option.value === selected)?.label ?? selected;
    const search = query.trim().toLowerCase();
    const matches = options.filter((option) =>
        option.label.toLowerCase().includes(search),
    );
    const activeIndex =
        matches[highlighted] && !matches[highlighted].disabled
            ? highlighted
            : matches.findIndex((option) => !option.disabled);

    useEffect(() => {
        inputRef.current?.setCustomValidity(
            required && !selected ? 'Select an employee from the list.' : '',
        );
    }, [required, selected]);

    const openDropdown = () => {
        const selectedIndex = matches.findIndex(
            (option) => option.value === selected && !option.disabled,
        );
        const nextIndex = selectedIndex >= 0 ? selectedIndex : 0;

        setHighlighted(nextIndex);
        setOpen(true);

        if (selectedIndex >= 0) {
            requestAnimationFrame(() => {
                listRef.current?.children
                    .item(selectedIndex)
                    ?.scrollIntoView({ block: 'nearest' });
            });
        }
    };

    const close = () => {
        setOpen(false);
        setQuery('');
        setHighlighted(0);
    };

    const choose = (next: string) => {
        close();

        if (value === undefined) {
            setLocalValue(next);
        }

        onChange?.(next);
    };

    return (
        <div className={`relative min-w-0 ${className ?? ''}`}>
            {name && (
                <input
                    disabled={disabled}
                    name={name}
                    type="hidden"
                    value={selected}
                />
            )}
            <Input
                aria-activedescendant={
                    open && activeIndex >= 0
                        ? `${listId}-${activeIndex}`
                        : undefined
                }
                aria-autocomplete="list"
                aria-controls={open ? listId : undefined}
                aria-expanded={open}
                aria-label={label}
                aria-required={required}
                autoComplete="off"
                className={selected && !disabled ? 'pr-16' : 'pr-9'}
                disabled={disabled}
                id={id}
                onBlur={close}
                onChange={(event) => {
                    setQuery(event.target.value);
                    setHighlighted(0);
                    setOpen(true);
                    listRef.current?.scrollTo({ top: 0 });
                }}
                onClick={openDropdown}
                onFocus={openDropdown}
                onKeyDown={(event) => {
                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();

                        if (!open) {
                            openDropdown();

                            return;
                        }

                        const step = event.key === 'ArrowDown' ? 1 : -1;

                        if (activeIndex >= 0) {
                            for (
                                let next = activeIndex + step;
                                next >= 0 && next < matches.length;
                                next += step
                            ) {
                                if (!matches[next].disabled) {
                                    setHighlighted(next);
                                    listRef.current?.children
                                        .item(next)
                                        ?.scrollIntoView({ block: 'nearest' });
                                    break;
                                }
                            }
                        }
                    } else if (
                        open &&
                        event.key === 'Enter' &&
                        !event.nativeEvent.isComposing
                    ) {
                        event.preventDefault();
                        const match = matches[activeIndex];

                        if (match) {
                            choose(match.value);
                        }
                    } else if (open && event.key === 'Escape') {
                        event.preventDefault();
                        event.stopPropagation();
                        close();
                    }
                }}
                placeholder={
                    open && selectedLabel ? selectedLabel : placeholder
                }
                ref={inputRef}
                role="combobox"
                value={open ? query : selectedLabel}
            />
            {selected && !disabled && (
                <Button
                    aria-label={`Clear ${label.toLowerCase()}`}
                    className="absolute top-1/2 right-7 size-7 -translate-y-1/2"
                    onClick={() => choose('')}
                    size="icon"
                    type="button"
                    variant="ghost"
                >
                    <X className="size-4" />
                </Button>
            )}
            <ChevronDown
                aria-hidden="true"
                className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
            {open && !disabled && (
                <div className="absolute z-50 mt-1 w-full rounded-md border bg-popover text-popover-foreground shadow-md">
                    <div
                        aria-label={`${label} options`}
                        className="max-h-60 overflow-y-auto p-1"
                        id={listId}
                        ref={listRef}
                        role="listbox"
                    >
                        {matches.map((option, index) => (
                            <button
                                aria-disabled={option.disabled}
                                aria-selected={selected === option.value}
                                className={`flex w-full items-center justify-between gap-2 rounded-sm px-3 py-2 text-left text-sm disabled:opacity-50 ${index === activeIndex ? 'bg-accent text-accent-foreground' : ''} ${selected === option.value ? 'font-medium text-primary' : ''}`}
                                disabled={option.disabled}
                                id={`${listId}-${index}`}
                                key={option.value}
                                onClick={() => choose(option.value)}
                                onMouseDown={(event) => event.preventDefault()}
                                onMouseEnter={() => {
                                    if (!option.disabled) {
                                        setHighlighted(index);
                                    }
                                }}
                                role="option"
                                tabIndex={-1}
                                type="button"
                            >
                                <span className="truncate">{option.label}</span>
                                {selected === option.value && (
                                    <Check className="size-4 shrink-0 text-primary" />
                                )}
                            </button>
                        ))}
                    </div>
                    {matches.length === 0 && (
                        <p
                            className="px-3 py-2 text-sm text-muted-foreground"
                            role="status"
                        >
                            {noMatchesMessage}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
