<?php

use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\Author\ContractPdfController;
use App\Http\Controllers\Duitku\DuitkuController;
use App\Http\Controllers\StoryOgImageController;
use App\Http\Controllers\MessageAttachmentController;

use App\Livewire\PrivacyPolicy;
use App\Http\Middleware\CheckMenuAccess;
use App\Livewire\Admin\CoinPackageIndex;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\ManageCarouselSubmissions;
use App\Livewire\Admin\ManageGenres;
use App\Livewire\Admin\ManageMessages;
use App\Livewire\Admin\ManagePremiumRequests;
use App\Livewire\Admin\ManageUsers;
use App\Livewire\Admin\StoryManager;
use App\Livewire\Admin\SystemSettings;
use App\Livewire\Admin\TransactionManagement;
use App\Livewire\Admin\WithdrawalIndex;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\Author\SignContract;
use App\Livewire\Author\WithdrawalIndex as AuthorWithdrawalIndex;
use App\Livewire\Chat\UserChat;
use App\Livewire\ContactSupport;
use App\Livewire\FollowingFeed;
use App\Livewire\FullNotificationList;
use App\Livewire\Home;
use App\Livewire\KisaBean\Topup;
use App\Livewire\KisaBean\TransactionHistory;
use App\Livewire\ManagePenNames;
use App\Livewire\PenNameProfile;
use App\Livewire\Profile;
use App\Livewire\Story\ApplyPremium;
use App\Livewire\Story\Chapter\ChapterEditor;
use App\Livewire\Story\Chapter\ManageStoryChapters;
use App\Livewire\Story\MyLibrary;
use App\Livewire\Story\MyStories;
use App\Livewire\Story\StoryChapters;
use App\Livewire\Story\StoryDetail;
use App\Livewire\Story\StoryIndex;
use App\Livewire\Story\StoryReader;
use App\Models\Chapter;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

use App\Livewire\Category\CategoryIndex;
use App\Livewire\Category\CategoryDetail;
use App\Livewire\MyPromotions;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', Home::class)->name('home');
Route::get('/stories/{story:slug}', StoryDetail::class)->name('stories.read');
Route::get('/stories', StoryIndex::class)->name('stories.index');
Route::get('/categories', CategoryIndex::class)->name('categories.index');
Route::get('/categories/{id}', CategoryDetail::class)->name('categories.show');
Route::get('/privacy', PrivacyPolicy::class)->name('privacy');
Route::get('/stories/{story:slug}/og.jpg', [StoryOgImageController::class, 'show'])->name('stories.og');

// tampilan pemberitahuan verifikasi
Route::get('/email/verify', VerifyEmail::class)->name('verification.notice');

Route::get('/email/verify/{id}/{hash}', function (Request $request) {

    $user = User::findOrFail($request->id);

    if ($user->hasVerifiedEmail()) {
        abort(403, 'Tautan verifikasi ini sudah tidak berlaku karena email kamu sudah terverifikasi.');
    }

    if (! hash_equals(
        sha1($user->getEmailForVerification()),
        $request->hash
    )) {
        abort(403);
    }

    $user->markEmailAsVerified();

    return redirect('/login')
        ->with('success', 'Email berhasil diverifikasi.');
})->middleware(['signed'])->name('verification.verify');

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::get('/register', Register::class)->name('register');

    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');

    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect('/')->with('success', 'Sampai jumpa lagi, Bro!');
    })->name('logout');

    Route::get('/messages/{message}/attachment', MessageAttachmentController::class)
        ->name('messages.attachment');

    Route::get('/profile', Profile::class)->name('profile');
    Route::get('/feed', FollowingFeed::class)->name('feed');
    Route::get('/my-stories', MyStories::class)->name('my-stories');
    Route::get('/library', MyLibrary::class)->name('library');
    Route::get('/author/stories/{story}/sign-contract', SignContract::class)->name('author.contract.sign');
    Route::get('/author/stories/{story}/contract/pdf', [ContractPdfController::class, 'download'])->name('author.contract.pdf');

    Route::get('/topup', Topup::class)->name('topup');

    Route::middleware(['owns.story'])->group(function () {
        Route::get('/my-stories/{story:slug}/manage', StoryChapters::class)->name('stories.manage');
        Route::get('/stories/{story}/chapters', ManageStoryChapters::class)->name('stories.chapters');
        Route::get('/stories/{story}/characters', ManageStoryChapters::class)->name('stories.characters');
        Route::get('/stories/{story}/chapters/{chapter}/editor', ChapterEditor::class)->name('chapters.editor');
    });

    Route::get('/stories/{story:slug}/chapters/{chapter:slug}', StoryReader::class)->name('stories.chapter.read');
    Route::get('/my-pen-names', ManagePenNames::class)->name('pen-names.index');
    Route::get('/author/{id}', PenNameProfile::class)->name('pen-name.show');

    // Route::middleware(['author.contract'])->group(function () {
    Route::get('/monetization/apply', ApplyPremium::class)->name('monetization.apply');
    // });

    Route::get('/kisa-bean/history', TransactionHistory::class)->name('kisa-bean.history');
    Route::get('/notifications', FullNotificationList::class)->name('notifications.index');

    Route::post('/topup/process', [DuitkuController::class, 'createTopup'])->name('topup.process');
    Route::get('/topup/return', [DuitkuController::class, 'returnPage'])->name('topup.return');
    Route::get('/withdrawals', AuthorWithdrawalIndex::class)->name('withdrawals.index');
    Route::get('/my-promotions', MyPromotions::class)->name('promotions');
    Route::get('/messages', UserChat::class)->name('messages.index');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/chapters/{id}/preview', function ($id) {
        $chapter = Chapter::with('story')->findOrFail($id);

        return view('admin.chapters.preview', compact('chapter'));
    })->name('chapters.preview');


    Route::middleware([CheckMenuAccess::class])->group(function () {
        Route::get('/dashboard', Dashboard::class)->name('dashboard');
        Route::get('/messages', ManageMessages::class)->name('messages');
        Route::get('/genres', ManageGenres::class)->name('genres');
        Route::get('/users', ManageUsers::class)->name('users');
        Route::get('/stories', StoryManager::class)->name('stories');
        Route::get('/premium-requests', ManagePremiumRequests::class)->name('premium-requests');
        Route::get('/banner-submissions', ManageCarouselSubmissions::class)->name('banner-submissions');

        Route::get('/transactions', TransactionManagement::class)->name('transactions.index');
        Route::get('/settings', SystemSettings::class)->name('settings');
        Route::get('/coin-packages', CoinPackageIndex::class)->name('coin-packages.index');
        Route::get('/withdrawals', WithdrawalIndex::class)->name('withdrawals.index');
    });
});

Route::get('auth/google', [SocialAuthController::class, 'redirectToGoogle']);
Route::get('auth/google/callback', [SocialAuthController::class, 'handleGoogleCallback']);
Route::post('/duitku/callback', [DuitkuController::class, 'callback'])->name('duitku.callback');
Route::get('/support', ContactSupport::class)->name('support');

Route::get('/logout', function () {
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect('/login');
})->name('logout');
