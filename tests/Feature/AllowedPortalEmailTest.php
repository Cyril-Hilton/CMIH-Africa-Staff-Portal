<?php

namespace Tests\Feature;

use App\Mail\{PortalCredentialsMail,LeaveApprovalNeededMail,LeaveApplicantStatusMail,LeaveCoverNotificationMail};
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Event,Mail};
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class AllowedPortalEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_account_access_and_leave_messages_pass_the_outbound_guard(): void
    {
        foreach([PortalCredentialsMail::class,LeaveApprovalNeededMail::class,LeaveApplicantStatusMail::class,LeaveCoverNotificationMail::class] as $class){
            $this->assertNotSame(false,Event::until(new MessageSending(new Email,['__laravel_mailable'=>$class])),$class);
        }
        foreach([\Illuminate\Auth\Notifications\ResetPassword::class,\App\Notifications\MerchandiserResetPassword::class] as $class){
            $this->assertNotSame(false,Event::until(new MessageSending(new Email,['__laravel_notification'=>$class])),$class);
        }
        foreach([[],['__laravel_mailable'=>\App\Mail\AwardCertificateMail::class],['__laravel_mailable'=>\App\Mail\SurveyBroadcastMail::class],['__laravel_notification'=>'PerformanceReminder']] as $data){
            $this->assertFalse(Event::until(new MessageSending(new Email,$data)));
        }
    }

    public function test_credentials_and_password_recovery_reach_the_transport_but_general_mail_is_blocked(): void
    {
        config(['mail.default'=>'array']);
        $user=User::factory()->create(['email'=>'staff@cmih.africa','contact_email'=>'staff@example.test','work_email'=>null]);
        Mail::to($user->contact_email)->send(new PortalCredentialsMail($user,'ExampleOnly!123'));
        $user->sendPasswordResetNotification('test-recovery-token');
        $transport=Mail::mailer('array')->getSymfonyTransport();
        $this->assertCount(2,$transport->messages());
        Mail::raw('Blocked reminder',fn($message)=>$message->to('staff@example.test')->subject('Performance reminder'));
        $this->assertCount(2,$transport->messages());
        $this->assertFalse(config('performance.email_enabled'));
        $this->assertFalse(config('creative.email_enabled'));
    }

    public function test_leave_approval_status_and_cover_messages_reach_the_transport(): void
    {
        config(['mail.default'=>'array']);
        [$staff,$manager,$cover]=User::factory()->count(3)->create()->all();
        $leave=\App\Models\LeaveApplication::create(['user_id'=>$staff->id,'line_manager_id'=>$manager->id,'covering_staff_id'=>$cover->id,'leave_type'=>'annual','start_date'=>'2026-12-07','end_date'=>'2026-12-11','status'=>'pending_manager']);
        Mail::to('manager@example.test')->send(new LeaveApprovalNeededMail($leave,$manager));
        Mail::to('staff@example.test')->send(new LeaveApplicantStatusMail($leave,'Approved'));
        Mail::to('cover@example.test')->send(new LeaveCoverNotificationMail($leave));
        $this->assertCount(3,Mail::mailer('array')->getSymfonyTransport()->messages());
    }
}
