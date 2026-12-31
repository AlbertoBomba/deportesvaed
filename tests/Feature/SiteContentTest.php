<?php

namespace Tests\Feature;

use App\Livewire\Components\Navigation;
use App\Livewire\ContactPage;
use App\Mail\ContactMessageMail;
use App\Models\CaseStudy;
use App\Models\NewsletterSubscription;
use App\Support\CaseStudyResource;
use App\Support\ManageCaseStudies;
use App\Support\ManageNewsletterSubscriptions;
use App\Support\NewsletterSubscriptionResource;
use App\Support\VideoEmbed;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;
use Lunar\FieldTypes\Text;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\MediaLibrary\Conversions\Jobs\PerformConversionsJob;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class SiteContentTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_navigation_groups_visible_children_beneath_their_parent_and_uses_its_image(): void
    {
        $this->prepareStorefront();
        Storage::fake('public');
        Queue::fake([PerformConversionsJob::class]);
        $parent = Collection::factory()->create(['attribute_data' => ['name' => new Text('Fútbol')], 'parent_id' => null]);
        $child = Collection::factory()->make([
            'collection_group_id' => $parent->collection_group_id,
            'attribute_data' => ['name' => new Text('Botas de fútbol')],
        ]);
        $child->appendToNode($parent)->save();
        $hidden = Collection::factory()->create(['attribute_data' => ['name' => new Text('Colección oculta')]]);
        $hidden->channels()->updateExistingPivot(Channel::getDefault()->id, ['enabled' => false]);
        $hiddenChild = Collection::factory()->make([
            'collection_group_id' => $hidden->collection_group_id,
            'attribute_data' => ['name' => new Text('Hija de colección oculta')],
        ]);
        $hiddenChild->appendToNode($hidden)->save();
        $image = $parent->addMedia(UploadedFile::fake()->image('football.jpg'))
            ->withCustomProperties(['primary' => true])->toMediaCollection('images', 'public');

        $menu = Livewire::test(Navigation::class)->assertSee('Quién es VAED')->assertSee('Deportes')
            ->assertSee('Personalización')->assertSee('Casos de éxito')->assertSee('Contacto')
            ->assertSee('Botas de fútbol')->assertDontSee('Colección oculta')->assertDontSee('Hija de colección oculta')
            ->assertSee($image->getUrl());

        $tree = $menu->instance()->menuCollections;
        $this->assertSame([$parent->id], array_column($tree, 'id'));
        $this->assertSame([$child->id], array_column($tree[0]['children'], 'id'));
        $this->get(route('about.view'))->assertOk()->assertSee('La Puebla de Montalbán');
        $this->get(route('contact.view'))->assertOk()->assertSee('gestion@vaed.es');
        Queue::assertPushed(PerformConversionsJob::class);
    }

    public function test_case_studies_list_paginates_twelve_and_never_exposes_drafts_or_scheduled_posts(): void
    {
        $this->prepareStorefront();
        CaseStudy::factory()->count(13)->sequence(fn (Sequence $sequence): array => ['title' => 'Trabajo público '.$sequence->index])->create();
        $draft = CaseStudy::factory()->create(['title' => 'Trabajo borrador privado', 'is_published' => false]);
        $scheduled = CaseStudy::factory()->create(['title' => 'Trabajo programado privado', 'published_at' => now()->addDay()]);
        $public = CaseStudy::query()->where('title', 'Trabajo público 12')->firstOrFail();

        $this->get(route('case-studies.index'))->assertOk()->assertSee('Trabajo público 12')->assertDontSee('Trabajo público 0')
            ->assertDontSee($draft->title)->assertDontSee($scheduled->title)
            ->assertViewHas('posts', fn ($posts): bool => $posts->count() === 12 && $posts->total() === 13);
        $this->get(route('case-studies.index', ['page' => 2]))->assertOk()->assertSee('Trabajo público 0');
        $this->get(route('case-studies.show', $draft->slug))->assertNotFound();
        $this->get(route('case-studies.show', $scheduled->slug))->assertNotFound();
        $this->get(route('sitemap'))->assertOk()->assertSee(route('case-studies.show', $public->slug))
            ->assertDontSee($draft->slug)->assertDontSee($scheduled->slug);
    }

    public function test_case_study_details_sanitize_text_and_offer_uploaded_and_external_videos(): void
    {
        $this->prepareStorefront();
        $post = CaseStudy::factory()->create([
            'body' => '<h2>Un equipo real</h2><script>window.hacked = true</script><img src="x" onerror="alert(1)">',
            'cover_image' => 'case-studies/cover.jpg', 'images' => ['case-studies/team.jpg'],
            'videos' => [
                ['type' => 'upload', 'path' => 'case-studies/videos/team.mp4'],
                ['type' => 'link', 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'],
            ],
        ]);

        $this->get(route('case-studies.show', $post->slug))->assertOk()->assertSee($post->title)
            ->assertSee('Un equipo real')->assertDontSee('window.hacked', false)->assertDontSee('onerror=', false)
            ->assertSee(Storage::disk('public')->url('case-studies/team.jpg'))
            ->assertSee(Storage::disk('public')->url('case-studies/videos/team.mp4'))
            ->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('Cargar vídeo')->assertSee('<template x-if="loadVideo">', false);
    }

    public function test_staff_can_create_edit_and_delete_work_with_images_and_both_video_types(): void
    {
        $this->prepareStorefront();
        Storage::fake('public');
        $this->signInStaff();

        $page = Livewire::test(ManageCaseStudies::class)->callAction(TestAction::make('create'), [
            'title' => 'Equipación del club', 'slug' => 'equipacion-club', 'summary' => 'Nuestro trabajo para el equipo.',
            'body' => '<p>Escudos y dorsales personalizados.</p>', 'is_published' => true, 'published_at' => now()->toDateTimeString(),
            'cover_image' => [UploadedFile::fake()->image('team.jpg')],
            'images' => [UploadedFile::fake()->image('detail.jpg')],
            'videos' => [
                ['type' => 'link', 'url' => 'https://vimeo.com/123456789'],
                ['type' => 'upload', 'path' => [UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4')]],
            ],
        ])->assertHasNoErrors();

        $post = CaseStudy::query()->sole();
        $this->assertSame('equipacion-club', $post->slug);
        Storage::disk('public')->assertExists($post->cover_image);
        Storage::disk('public')->assertExists($post->images[0]);
        Storage::disk('public')->assertExists(collect($post->videos)->firstWhere('type', 'upload')['path']);
        $this->assertTrue($post->is_published);

        $page->callAction(TestAction::make('edit')->table($post), ['title' => 'Trabajo actualizado', 'is_published' => false])->assertHasNoErrors();
        $post->refresh();
        $this->assertSame('Trabajo actualizado', $post->title);
        $this->assertFalse($post->is_published);
        $page->callAction(TestAction::make('delete')->table($post))->assertHasNoErrors();
        $this->assertModelMissing($post);
    }

    #[TestWith(['javascript:alert(1)'])]
    #[TestWith(['https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ'])]
    #[TestWith(['https://example.com/video'])]
    public function test_case_study_editor_rejects_untrusted_video_links(string $url): void
    {
        $this->prepareStorefront();
        $this->signInStaff();

        Livewire::test(ManageCaseStudies::class)->callAction(TestAction::make('create'), [
            'title' => 'Un trabajo', 'slug' => 'un-trabajo', 'summary' => 'Resumen del trabajo.', 'body' => '<p>Detalles del trabajo.</p>',
            'published_at' => now()->toDateTimeString(), 'videos' => [['type' => 'link', 'url' => $url]],
        ])->assertHasErrors();

        $this->assertDatabaseCount('case_studies', 0);
    }

    #[TestWith(['https://youtu.be/dQw4w9WgXcQ', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'])]
    #[TestWith(['https://vimeo.com/123456789', 'https://player.vimeo.com/video/123456789'])]
    public function test_supported_video_links_use_only_trusted_embed_hosts(string $url, string $embed): void
    {
        $this->assertSame($embed, VideoEmbed::url($url));
    }

    public function test_contact_sends_to_management_and_stores_newsletter_consent_only_when_selected(): void
    {
        $this->prepareStorefront();
        Mail::fake();

        $form = $this->contactForm()->set('newsletter', true)->call('submit')->assertHasNoErrors()->assertSet('sent', true);

        $subscription = NewsletterSubscription::query()->sole();
        $this->assertSame('ana@example.test', $subscription->email);
        $this->assertNotNull($subscription->consented_at);
        $this->assertSame('contact', $subscription->consent_source);
        Mail::assertSent(ContactMessageMail::class, function (ContactMessageMail $mail): bool {
            $mail->assertSeeInHtml('Queremos equipar a nuestro equipo.');

            return $mail->hasTo('gestion@vaed.es') && $mail->hasReplyTo('ANA@EXAMPLE.TEST');
        });

        $form->set('name', 'Ana')->set('email', 'ana@example.test')->set('message', 'Una nueva consulta para el equipo.')
            ->set('privacyAccepted', true)->set('newsletter', true)->call('submit')->assertHasNoErrors();
        $this->assertDatabaseCount('newsletter_subscriptions', 1);
    }

    public function test_contact_does_not_subscribe_a_customer_without_the_optional_checkbox(): void
    {
        $this->prepareStorefront();
        Mail::fake();

        $this->contactForm()->call('submit')->assertHasNoErrors()->assertSet('sent', true);

        $this->assertDatabaseCount('newsletter_subscriptions', 0);
        Mail::assertSent(ContactMessageMail::class, fn (ContactMessageMail $mail): bool => ! $mail->newsletter);
    }

    public function test_contact_validation_requires_valid_details_and_privacy_acceptance(): void
    {
        $this->prepareStorefront();
        Mail::fake();

        Livewire::test(ContactPage::class)->set('name', '  ')->set('email', 'invalid')->set('message', 'short')->set('newsletter', true)
            ->call('submit')->assertHasErrors(['name', 'email', 'message', 'privacyAccepted'])->assertSet('sent', false)
            ->assertSee('Debes leer y aceptar la política de privacidad.');
        $this->contactForm()->set('website', 'spam.example')->call('submit')->assertHasErrors('website')->assertSet('sent', false);

        $this->assertDatabaseCount('newsletter_subscriptions', 0);
        Mail::assertNothingSent();
    }

    public function test_contact_rate_limits_repeated_messages_without_sending_the_sixth(): void
    {
        $this->prepareStorefront();
        Mail::fake();
        for ($count = 0; $count < 5; $count++) {
            $this->contactForm()->call('submit')->assertHasNoErrors();
        }

        $this->contactForm()->set('newsletter', true)->call('submit')->assertHasErrors('contact')->assertSet('sent', false);

        Mail::assertSentCount(5);
        $this->assertDatabaseCount('newsletter_subscriptions', 0);
    }

    public function test_contact_mail_failure_is_reported_without_claiming_success_or_recording_a_subscription(): void
    {
        $this->prepareStorefront();
        Exceptions::fake();
        Mail::shouldReceive('to')->once()->with('gestion@vaed.es')->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new TransportException('SMTP unavailable'));

        $this->contactForm()->set('newsletter', true)->call('submit')->assertHasErrors('contact')
            ->assertSet('sent', false)->assertSet('name', 'Ana');

        Exceptions::assertReported(TransportException::class);
        $this->assertDatabaseCount('newsletter_subscriptions', 0);
    }

    public function test_newsletter_can_be_unsubscribed_by_staff_and_cannot_be_accessed_without_permission(): void
    {
        $this->prepareStorefront();
        $subscription = NewsletterSubscription::factory()->create();
        $this->get(CaseStudyResource::getUrl('index', panel: 'lunar'))->assertRedirect();
        $this->get(NewsletterSubscriptionResource::getUrl('index', panel: 'lunar'))->assertRedirect();
        $this->actingAs(Staff::factory()->create(['admin' => false]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));
        Livewire::test(ManageNewsletterSubscriptions::class)->assertForbidden();
        Livewire::test(ManageCaseStudies::class)->assertForbidden();
        $this->signInStaff();

        Livewire::test(ManageNewsletterSubscriptions::class)
            ->callAction(TestAction::make('unsubscribe')->table($subscription))->assertHasNoErrors();

        $this->assertNotNull($subscription->fresh()->withdrawn_at);
    }

    private function prepareStorefront(): void
    {
        config(['scout.driver' => null, 'mail.default' => 'smtp', 'media-library.queue_conversions_after_database_commit' => false]);
        app()->setLocale('en');
        Channel::factory()->create(['default' => true]);
        Currency::factory()->create(['code' => 'EUR', 'default' => true, 'exchange_rate' => 1]);
        CustomerGroup::factory()->create(['default' => true]);
        Language::factory()->create(['code' => 'en', 'default' => true]);
    }

    private function contactForm(): Testable
    {
        return Livewire::test(ContactPage::class)->set('name', 'Ana')->set('email', 'ANA@EXAMPLE.TEST')
            ->set('message', 'Queremos equipar a nuestro equipo.')->set('privacyAccepted', true);
    }

    private function signInStaff(): void
    {
        $this->actingAs(Staff::factory()->create(['admin' => true]), 'staff');
        Filament::setCurrentPanel(Filament::getPanel('lunar'));
    }
}
