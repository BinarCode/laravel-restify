<?php

namespace Binaryk\LaravelRestify\Exceptions\Solutions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use OpenAI\Laravel\Facades\OpenAI;
use Spatie\Backtrace\Backtrace;
use Spatie\Backtrace\Frame;
use Throwable;

class OpenAiSolution
{
    protected string $solution;

    public function __construct(protected Throwable $throwable)
    {
        $this->solution = Cache::remember('restify-solution-'.sha1($this->throwable->getTraceAsString()),
            now()->addHour(),
            fn () => OpenAI::chat()->create([
                'model' => config('restify.ai_solutions.model', 'gpt-4.1-mini'),
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $this->generatePrompt($this->throwable),
                    ],
                    [
                        'role' => 'system',
                        'content' => 'Provide a concise solution to the problem described, tailored for a Laravel application using the Restify framework. Avoid explanations, examples, or code snippets. Respond with only the direct answer.',
                    ],
                ],
                'max_tokens' => config('restify.ai_solutions.max_tokens', 1000),
                'temperature' => 0,
            ])->choices[0]->message->content
        );
    }

    public function getSolutionTitle(): string
    {
        return 'AI Generated Solution';
    }

    public function getSolutionDescription(): string
    {
        return view('restify::prompts.solution', [
            'solution' => $this->solution,
        ])->render();
    }

    /**
     * @return array<int, string>
     */
    public function getDocumentationLinks(): array
    {
        return [];
    }

    protected function getApplicationFrame(Throwable $throwable): ?Frame
    {
        $backtrace = Backtrace::createForThrowable($throwable)->applicationPath(base_path());
        $frames = $backtrace->frames();

        return $frames[$backtrace->firstApplicationFrameIndex()] ?? null;
    }

    protected function generatePrompt(Throwable $throwable): string
    {
        $applicationFrame = $this->getApplicationFrame($throwable);

        $snippet = $applicationFrame === null
            ? ''
            : Collection::make($applicationFrame->getSnippet(15))->map(fn ($line, $number) => $number.' '.$line)->join(PHP_EOL);

        return (string) view('restify::prompts.prompt', [
            'snippet' => $snippet,
            'file' => $applicationFrame->file ?? $throwable->getFile(),
            'line' => $applicationFrame->lineNumber ?? $throwable->getLine(),
            'exception' => $throwable->getMessage(),
        ]);
    }
}
