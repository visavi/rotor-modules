<?php

declare(strict_types=1);

namespace Modules\StyleEditor\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EditorController extends Controller
{
    private string $cssPath;
    private string $jsPath;

    /**
     * Конструктор
     */
    public function __construct()
    {
        $this->cssPath = public_path('assets/custom.css');
        $this->jsPath = public_path('assets/custom.js');
    }

    /**
     * Главная страница
     */
    public function index(): View
    {
        $css = file_exists($this->cssPath) ? file_get_contents($this->cssPath) : '';
        $canEditJs = isAdmin(User::BOSS);
        $js = $canEditJs && file_exists($this->jsPath) ? file_get_contents($this->jsPath) : '';

        return view('style_editor::admin/editor/index', compact('css', 'js', 'canEditJs'));
    }

    /**
     * Сохранение стилей, скрипты меняет только босс
     *
     * Скрипт выполняется на всех страницах у всех, и админ мог бы через него
     * действовать от имени босса
     */
    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'css' => ['nullable', 'string'],
            'js'  => ['nullable', 'string'],
        ]);

        // Пустое поле приходит null: файл очищается
        $css = $data['css'] ?? '';
        $js = $data['js'] ?? '';

        if (! is_writable(dirname($this->cssPath))) {
            return redirect()
                ->route('admin.editor.index')
                ->with('danger', __('style_editor::editor.not_writable'));
        }

        file_put_contents($this->cssPath, $css);

        if (isAdmin(User::BOSS)) {
            file_put_contents($this->jsPath, $js);
        }

        return redirect()
            ->route('admin.editor.index')
            ->with('success', __(isAdmin(User::BOSS) ? 'style_editor::editor.saved' : 'style_editor::editor.css_saved'));
    }
}
