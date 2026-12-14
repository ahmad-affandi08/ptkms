import { router } from '@inertiajs/react';
import { Alert, Button, Group, Text } from '@mantine/core';
import {
    IconAlertTriangle,
    IconThumbDown,
    IconThumbUp,
} from '@tabler/icons-react';
import { Rich } from './rich';

export type FullArticle = {
    slug: string;
    title: string;
    summary: string | null;
    steps: string[];
    tip: string | null;
    helpful: boolean | null;
};

/** Isi satu artikel di back office: langkah bernomor, catatan, dan "membantu atau tidak". */
export function ArticleBody({
    article,
    feedbackUrl,
    onRated,
}: {
    article: FullArticle;
    feedbackUrl: string;
    onRated?: (helpful: boolean) => void;
}) {
    const rate = (helpful: boolean) =>
        router.post(
            feedbackUrl,
            { helpful },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => onRated?.(helpful),
            },
        );

    return (
        <>
            <ol className="m-0 flex list-none flex-col gap-3 p-0">
                {article.steps.map((step, i) => (
                    <li key={i} className="flex items-start gap-3">
                        <span
                            aria-hidden
                            className="flex size-6 flex-none items-center justify-center rounded-full bg-[#fbe6e6] text-xs font-bold text-[#982a2d]"
                        >
                            {i + 1}
                        </span>
                        <Text size="sm" component="span" lh={1.55}>
                            <Rich text={step} />
                        </Text>
                    </li>
                ))}
            </ol>
            {article.tip && (
                <Alert
                    color="yellow"
                    mt="md"
                    icon={<IconAlertTriangle size={18} />}
                >
                    <Rich text={article.tip} />
                </Alert>
            )}
            <Group mt="lg" gap="xs">
                <Text size="sm" fw={600}>
                    Apakah ini membantu?
                </Text>
                <Button
                    size="xs"
                    variant={article.helpful === true ? 'filled' : 'default'}
                    leftSection={<IconThumbUp size={15} />}
                    onClick={() => rate(true)}
                >
                    Ya
                </Button>
                <Button
                    size="xs"
                    variant={article.helpful === false ? 'filled' : 'default'}
                    leftSection={<IconThumbDown size={15} />}
                    onClick={() => rate(false)}
                >
                    Tidak
                </Button>
            </Group>
        </>
    );
}
