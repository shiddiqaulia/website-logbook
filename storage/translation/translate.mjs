import { env, pipeline } from '@huggingface/transformers';
import { fileURLToPath } from 'node:url';
import { text } from 'node:stream/consumers';

env.allowRemoteModels = false;
env.localModelPath = fileURLToPath(new URL('./models/', import.meta.url));
env.useFSCache = false;

try {
    const source = (await text(process.stdin)).trim();
    const translate = await pipeline('translation', 'Xenova/opus-mt-id-en', {
        dtype: 'q8',
        session_options: { intraOpNumThreads: 2, interOpNumThreads: 1 },
    });
    const segmenter = new Intl.Segmenter('id', { granularity: 'sentence' });
    const output = [];
    for (const line of source.split(/\r?\n/)) {
        const sentences = Array.from(segmenter.segment(line), part => part.segment.trim()).filter(Boolean);
        const translated = [];
        for (const sentence of sentences) {
            const chunks = sentence.match(/.{1,450}(?:\s+|$)|.{1,450}/gu) ?? [];
            for (const chunk of chunks) {
                const [result] = await translate(chunk.trim(), { max_new_tokens: 500 });
                translated.push(result.translation_text.trim());
            }
        }
        output.push(translated.join(' '));
    }
    process.stdout.write(JSON.stringify({ translation: output.join('\n').trim() }));
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
