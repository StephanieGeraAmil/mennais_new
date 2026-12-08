<?php

namespace App\Http\Controllers;
use App\Enums\InscriptionTypeEnum;
use App\Http\Requests\SimpleInscriptionRequest;
use App\Mail\AdminInscriptionMail;
use App\Mail\FacetofaceInscriptionMail;
use App\Models\Inscription;
use App\Models\GroupInscription;
use App\Models\Payment;
use App\Models\UserData;
use App\Models\Attendance; 
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SimpleInscriptionController extends Controller
{
    
    public function simpleInscription()
    {
        return view('inscription.simple');
    }
    
    
    
    public function simpleInscriptionStore(SimpleInscriptionRequest $request)
    {
    
  
        if (env('PRESENCIAL_SPOTS', false)) {
            try {
                 // Individual presencial inscriptions
                $individualSpots = Inscription::where(
                    'type',
                    InscriptionTypeEnum::HIBRIDO->value
                )->count();

                // Hybrid spots purchased through group inscriptions
                $groupSpots = GroupInscription::sum('quantity_hybrid_avaiable');
           
                // Total occupied spots
                $occupiedSpots = $individualSpots + $groupSpots;

                // Maximum capacity
                $maxSpots =env('PRESENCIAL_SPOTS');
                // dd([
                //     'individualSpots' => $individualSpots,
                //     'groupSpots' => $groupSpots,
                //     'occupiedSpots' => $occupiedSpots,
                //     'maxSpots' => $maxSpots,
                //     'remainingSpots' => $maxSpots - $occupiedSpots,
                // ]);
                if ($occupiedSpots >= $maxSpots) {
                    session()->flash(
                        'error',
                        'Lo sentimos, no hay más cupos disponibles.'
                    );

                    return redirect('/simple_inscription');
                }

            } catch (\Throwable $th) {
                Log::error("Error checking presencial spots: ".$th);
            }
        }

        $validated_data = $request->validated();

        $clean_name = preg_replace('/[^A-Za-z0-9\-]/', '_', $request->get('name'));
        $image_name = Carbon::now()->format('dmyHis')."_".$clean_name.".".$request->payment_file->extension();
        $request->payment_file->move(public_path('images'),$image_name);        
        
        $payment = Payment::create([
            'url_payment'=>"/images/".$image_name,
            'amount_deposited'=>$validated_data['amount_deposited'] ?? 0,
            'reference'=>$validated_data['payment_ref'] ?? ""
        ]);
        
        $user_data = UserData::create([
            // 'name'=>$validated_data['name']." ".$validated_data['lastname'],
            'name'=>$validated_data['name'] ,
            'document'=>Arr::get($validated_data, "document"),
            'email'=>$validated_data['email'],
            'extra' => isset($validated_data['extra']) ? json_encode($validated_data['extra']) : json_encode([]),
            'city'=>$validated_data['city'],
            'institution_name'=>$validated_data['institution_name'],
            'institution_type'=>$validated_data['institution_type'],
            'user_rol'=>$validated_data['user_rol'],
        ]);
        
        
        /**
        * Create Inscription
        */
        $inscription = Inscription::create([
            'user_data_id'=>$user_data->id,
            // 'payment_id'=>$payment ? $payment->id : null,
            'payment_id'=>$payment->id,
            'status'=>1,
            'type'=>Arr::get($validated_data,"type")
            // 'type' => 'hibrido',
        ]);
        try {

            Mail::to($user_data->email)->send(new FacetofaceInscriptionMail($inscription));   
            Mail::to(env('ADMIN_EMAIL', "cgerauy@gmail.com"))->send(new AdminInscriptionMail($inscription));     
            session()->flash('msg', 'Inscripción realizada con exito!!!');
        } catch (\Throwable $th) {
            Log::error("error: ".$th);
            Log::error("SimpleInscriptionController::Email: ".$user_data->email."; ".env('ADMIN_EMAIL'));
            session()->flash('msg', 'Inscripción realizada con exito. En caso de no recibir el email, contactese con Audec');
        }        
        
        session()->flash('msg', 'Inscripción realizada con exito!!!');
       
   
        //if AUTO_ACREDITATION true it wont need the default that is false
        if (env('AUTO_ACREDITATION', false)) {
            try {
                Attendance::create([
                    'inscription_id' => $inscription->id,
                    'date' => Carbon::now(),
                    'user_id' => 0,
                    'type' => InscriptionTypeEnum::HIBRIDO
                ]);
               
             return view('welcomePresencial')->with('userData', $inscription->userData);
            } catch (\Throwable $th) {
                   Log::error('Attendance creation failed', [
                        'inscription_id' => $inscription->id,
                        'error' => $th->getMessage(),
                        'file' => $th->getFile(),
                        'line' => $th->getLine()
                    ]);

                    // throw $th;
            }
            
        }else{
            return redirect('/simple_inscription');    
        }
     
       
    }
    
    
}
