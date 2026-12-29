<?php

declare(strict_types=1);

namespace RunApi\Seedance\Tests\Unit;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use RunApi\Core\ClientOptions;
use RunApi\Core\Tests\Fixtures\QueueHttpClient;
use RunApi\Seedance\Models\CompletedVideoTaskResponse;
use RunApi\Seedance\Resources\TextToVideo;
use RunApi\Seedance\SeedanceClient;

final class SeedanceClientTest extends TestCase
{
    public function testExposesTypedResources(): void
    {
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: new QueueHttpClient([]), maxRetries: 0));

        self::assertInstanceOf(TextToVideo::class, $client->textToVideo);
    }

    public function testTextToVideoCreate(): void
    {
        $transport = new QueueHttpClient([new Response(200, [], '{"id":"task_1"}')]);
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        self::assertSame('task_1', $client->textToVideo->create([
            'model' => 'seedance-2.0',
            'prompt' => 'A cat walking through a garden'])->id);
        self::assertSame('/api/v1/seedance/text_to_video', $transport->requests[0]->getUri()->getPath());
    }

    public function testTextToVideoCreateMini(): void
    {
        $transport = new QueueHttpClient([new Response(200, [], '{"id":"task_mini"}')]);
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        self::assertSame('task_mini', $client->textToVideo->create([
            'model' => 'seedance-2-mini',
            'prompt' => 'A compact cinematic scene',
            'reference_video_urls' => ['https://storage.googleapis.com/gtv-videos-bucket/sample/ForBiggerJoyrides.mp4'],
            'reference_audio_urls' => ['https://cdn.runapi.ai/public/samples/music.mp3'],
            'output_resolution' => '720p',
            'aspect_ratio' => 'auto',
            'duration_seconds' => 8,
            'generate_audio' => false])->id);
    }

    public function testTextToVideoCreateSeedance25(): void
    {
        $transport = new QueueHttpClient([new Response(200, [], '{"id":"task_25"}')]);
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        self::assertSame('task_25', $client->textToVideo->create([
            'model' => 'seedance-2.5',
            'prompt' => 'Match the reference media',
            'reference_image_urls' => ['https://cdn.runapi.ai/public/samples/reference.jpg'],
            'reference_video_urls' => ['https://cdn.runapi.ai/public/samples/reference.mp4'],
            'output_resolution' => '4k',
            'duration_seconds' => -1,
            'return_last_frame' => true,
            'output_format' => 'mov'])->id);

        $body = json_decode((string) $transport->requests[0]->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('4k', $body['output_resolution']);
        self::assertTrue($body['return_last_frame']);
        self::assertSame('mov', $body['output_format']);
    }

    public function testFlashSendsReferenceControlsWithoutPrompt(): void
    {
        $transport = new QueueHttpClient([new Response(200, [], '{"id":"task_flash"}')]);
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));
        $params = [
            'model' => 'seedance-2.5-flash',
            'reference_audio_urls' => ['https://cdn.runapi.ai/public/samples/music.mp3'],
            'omni_reference_task_type' => 'reference',
            'output_resolution' => '720p',
            'duration_seconds' => -1,
        ];

        self::assertSame('task_flash', $client->textToVideo->create($params)->id);
        self::assertSame('POST', $transport->requests[0]->getMethod());
        self::assertSame('/api/v1/seedance/text_to_video', $transport->requests[0]->getUri()->getPath());
        self::assertSame($params, json_decode((string) $transport->requests[0]->getBody(), true, 512, JSON_THROW_ON_ERROR));
    }

    public function testSeedance25DraftAndSeedance26Models(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"id":"task_draft"}'),
            new Response(200, [], '{"id":"task_render"}'),
            new Response(200, [], '{"id":"task_26"}'),
            new Response(200, [], '{"id":"task_26f"}'),
        ]);
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        self::assertSame('task_draft', $client->textToVideo->create([
            'model' => 'seedance-2.5',
            'prompt' => 'Beach sunset',
            'draft' => true,
            'output_resolution' => '480p',
        ])->id);
        self::assertSame('task_render', $client->textToVideo->create([
            'model' => 'seedance-2.5',
            'source_task_id' => 'task_draft',
            'output_resolution' => '4k',
        ])->id);
        self::assertSame('task_26', $client->textToVideo->create([
            'model' => 'seedance-2.6',
            'reference_audio_urls' => ['https://cdn.runapi.ai/public/samples/music.mp3'],
            'output_resolution' => '1080p',
        ])->id);
        self::assertSame('task_26f', $client->textToVideo->create([
            'model' => 'seedance-2.6-flash',
            'reference_audio_urls' => ['https://cdn.runapi.ai/public/samples/music.mp3'],
            'output_resolution' => '1080p',
        ])->id);

        $renderBody = json_decode((string) $transport->requests[1]->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('task_draft', $renderBody['source_task_id']);
        self::assertSame('4k', $renderBody['output_resolution']);
    }

    public function testTextToVideoSendsAutomaticDurationForSeedance2(): void
    {
        foreach (['seedance-2.0', 'seedance-2.0-fast', 'seedance-2-mini'] as $model) {
            $transport = new QueueHttpClient([new Response(200, [], '{"id":"task_auto"}')]);
            $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

            $client->textToVideo->create([
                'model' => $model,
                'prompt' => 'A drone shot over mountains',
                'duration_seconds' => -1]);

            $body = json_decode((string) $transport->requests[0]->getBody(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame($model, $body['model']);
            self::assertSame(-1, $body['duration_seconds']);
        }
    }

    public function testTextToVideoSendsSeedForSeedance15Pro(): void
    {
        $transport = new QueueHttpClient([new Response(200, [], '{"id":"task_15_seed"}')]);
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $client->textToVideo->create([
            'model' => 'seedance-1.5-pro',
            'prompt' => 'A serene lake at dawn',
            'aspect_ratio' => '16:9',
            'duration_seconds' => 4,
            'seed' => 42]);

        $body = json_decode((string) $transport->requests[0]->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(42, $body['seed']);
    }

    public function testTextToVideoSendsSeedForV1ProFast(): void
    {
        $transport = new QueueHttpClient([new Response(200, [], '{"id":"task_fast_seed"}')]);
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $client->textToVideo->create([
            'model' => 'seedance-v1-pro-fast',
            'prompt' => 'Animate the frame quickly',
            'first_frame_image_url' => 'https://cdn.runapi.ai/public/samples/image.jpg',
            'duration_seconds' => 5,
            'seed' => 42]);

        $body = json_decode((string) $transport->requests[0]->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(42, $body['seed']);
    }

    public function testTextToVideoAcceptsSeedance2Generated4k(): void
    {
        $transport = new QueueHttpClient([new Response(200, [], '{"id":"task_4k"}')]);
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        self::assertSame('task_4k', $client->textToVideo->create([
            'model' => 'seedance-2.0',
            'prompt' => 'A cinematic city flyover',
            'output_resolution' => '4k'])->id);

        $body = json_decode((string) $transport->requests[0]->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('4k', $body['output_resolution']);
    }



    public function testTextToVideoRunReturnsTypedCompletedResponse(): void
    {
        $transport = new QueueHttpClient([
            new Response(200, [], '{"id":"task_1"}'),
            new Response(200, [], '{"id":"task_1","status":"completed","videos":[{"url":"https://file.runapi.ai/video.mp4"}],"usage":{"cost":0.05}}')]);
        $client = new SeedanceClient(new ClientOptions(apiKey: 'k', httpClient: $transport, maxRetries: 0));

        $result = $client->textToVideo->run([
            'model' => 'seedance-2.0',
            'prompt' => 'A cat walking through a garden']);

        self::assertInstanceOf(CompletedVideoTaskResponse::class, $result);
        self::assertSame('https://file.runapi.ai/video.mp4', $result->videos[0]->url);
    }


}
