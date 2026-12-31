import { Link } from '@inertiajs/react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

export type PaginationLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export default function Pagination({
    links,
    perPage,
    onPerPageChange,
}: {
    links?: PaginationLink[];
    perPage?: number;
    onPerPageChange?: (perPage: number) => void;
}) {
    const pageLinks = links && links.length > 3 ? links : [];

    if (!onPerPageChange && pageLinks.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center gap-2">
            {onPerPageChange && (
                <div className="mr-2 flex items-center gap-2 text-sm text-muted-foreground">
                    <span>Rows per page</span>
                    <Select
                        value={String(perPage ?? 10)}
                        onValueChange={(value) => onPerPageChange(Number(value))}
                    >
                        <SelectTrigger aria-label="Rows per page" className="h-9 w-20">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent side="top" avoidCollisions>
                            {[10, 25, 50].map((size) => (
                                <SelectItem key={size} value={String(size)}>
                                    {size}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}
            {pageLinks.map((link, index) =>
                link.url ? (
                    <Link
                        key={index}
                        href={link.url}
                        className={`rounded-md border px-3 py-1.5 text-sm ${
                            link.active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-card text-foreground hover:bg-muted'
                        }`}
                        dangerouslySetInnerHTML={{
                            __html: link.label,
                        }}
                    />
                ) : (
                    <span
                        key={index}
                        className="rounded-md border border-border px-3 py-1.5 text-sm text-muted-foreground opacity-50"
                        dangerouslySetInnerHTML={{
                            __html: link.label,
                        }}
                    />
                ),
            )}
        </div>
    );
}

export function PaginationFooter({
    currentPage,
    lastPage,
    total,
    itemLabel = 'records',
    links,
    perPage,
    onPerPageChange,
}: {
    currentPage?: number;
    lastPage?: number;
    total?: number;
    itemLabel?: string;
    links?: PaginationLink[];
    perPage?: number;
    onPerPageChange?: (perPage: number) => void;
}) {
    const hasMeta =
        typeof currentPage === 'number' &&
        typeof lastPage === 'number' &&
        typeof total === 'number';
    const hasPagination =
        Boolean(onPerPageChange) || Boolean(links && links.length > 3);

    if (!hasMeta && !hasPagination) {
        return null;
    }

    return (
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border/60 bg-muted/20 px-5 py-3">
            {hasMeta ? (
                <span className="text-xs text-muted-foreground">
                    Showing page {currentPage} of {lastPage} (
                    {total.toLocaleString()} total {itemLabel})
                </span>
            ) : (
                <span />
            )}
            <div className="ml-auto">
                <Pagination
                    links={links}
                    perPage={perPage}
                    onPerPageChange={onPerPageChange}
                />
            </div>
        </div>
    );
}
