import { Link } from '@inertiajs/react';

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
                <label className="mr-2 flex items-center gap-2 text-sm text-muted-foreground">
                    Rows per page
                    <select
                        value={perPage}
                        onChange={(event) =>
                            onPerPageChange(Number(event.target.value))
                        }
                        className="h-9 rounded-md border border-input bg-background px-2 text-sm text-foreground"
                    >
                        {[10, 25, 50].map((size) => (
                            <option key={size} value={size}>
                                {size}
                            </option>
                        ))}
                    </select>
                </label>
            )}
            {pageLinks.map((link, index) =>
                link.url ? (
                    <Link
                        key={index}
                        href={link.url}
                        className={`rounded-md border px-3 py-1.5 text-sm ${
                            link.active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-white text-foreground hover:bg-muted'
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
