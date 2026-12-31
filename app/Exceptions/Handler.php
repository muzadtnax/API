<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Validation\ValidationException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of exception types with their corresponding HTTP status codes.
     *
     * @var array
     */
    protected $dontReport = [
        //
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    /**
     * Render an exception into an HTTP response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Throwable  $e
     * @return \Illuminate\Http\Response
     */
    public function render($request, Throwable $e)
    {
        $this->request = $request;

        if ($e instanceof ValidationException) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Validasi gagal.',
                'errors' => $e->errors(),
            ], 422);
        }

        if ($e instanceof ModelNotFoundException || $e instanceof NotFoundHttpException) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Resource tidak ditemukan.',
            ], 404);
        }

        if ($e->getCode() == 403) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak memiliki izin untuk mengakses resource ini.',
            ], 403);
        }

        if ($request->expectsJson()) {
            return new JsonResponse([
                'success' => false,
                'message' => 'Terjadi kesalahan internal server.',
            ], 500);
        }

        return parent::render($request, $e);
    }

    /**
     * Report or log an exception.
     *
     * @param  \Throwable  $e
     * @return void
     */
    public function report(Throwable $e)
    {
        if ($this->shouldReport($e)) {
            $message = '[' . $request->method() . '] ' . $request->fullUrl() . PHP_EOL;
            $message .= 'Error: ' . $e->getMessage() . PHP_EOL;
            $message .= 'IP: ' . $request->ip() . PHP_EOL;

            \Log::error($message);
        }

        parent::report($e);
    }
}