import { createHash } from 'node:crypto';
import { mkdir, readFile, rename, writeFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { dirname } from 'node:path';

const revision = 'c38ef36';
const model = 'Xenova/opus-mt-id-en';
const files = {
    'config.json': 'e8fe07ea417e891275ce8e44588b34148bc04861be03ed8a3287e34e99e91bf6',
    'generation_config.json': 'cec8dec2c5df02c7c155b736f459ad5b0cf28072649b77fd8bfe5af918cd370d',
    'tokenizer.json': 'a14ba2391d9a1a4be8d6515590d1dcdf548a7701caf2eb431070784f23e06861',
    'tokenizer_config.json': '8e8e398e97233461d3c87cdb5a2a0418ece9bdb542daf379dabb4045315d97cd',
    'onnx/decoder_model_merged_quantized.onnx': 'd65eeab370c2873bdf22a7b2b311f0f636aa693b8edd55c60b6b1db8473268dd',
    'onnx/encoder_model_quantized.onnx': 'c5ab889ecf81e120e53f0f39800c0609d8d77b6c4a32212d73a85e3cfeb66293',
};

function sha256(bytes) {
    return createHash('sha256').update(bytes).digest('hex');
}

for (const [name, checksum] of Object.entries(files)) {
    const destination = fileURLToPath(new URL(`./models/${model}/${name}`, import.meta.url));
    const existing = await readFile(destination).catch(error => {
        if (error.code !== 'ENOENT') throw error;
        return null;
    });
    if (existing && sha256(existing) === checksum) {
        console.log(`Tersedia: ${name}`);
        continue;
    }
    const response = await fetch(`https://huggingface.co/${model}/resolve/${revision}/${name}`, {
        signal: AbortSignal.timeout(180_000),
    });
    if (!response.ok) throw new Error(`Unduhan gagal: ${name} (HTTP ${response.status})`);
    const bytes = Buffer.from(await response.arrayBuffer());
    if (sha256(bytes) !== checksum) throw new Error(`Checksum tidak cocok: ${name}`);
    await mkdir(dirname(destination), { recursive: true });
    await writeFile(destination + '.download', bytes);
    await rename(destination + '.download', destination);
    console.log(`Terpasang: ${name}`);
}
