<?php

namespace App\Http\Controllers;

use App\Helpers\JsonResponse;
use App\Http\Requests\OfferRequest;
use App\Http\Resources\OfferResource;
use App\Interfaces\OfferRepositoryInterface;
use App\Models\InvoiceItem;
use App\Models\Offer;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;

class OfferController extends BaseController
{

    protected mixed $crudRepository;

    public function __construct(OfferRepositoryInterface $pattern)
    {
        $this->crudRepository = $pattern;
    }

    public function index()
    {
        try {
            $offer = OfferResource::collection($this->crudRepository->all(
                [],
                [],
                ['*']
            ));
            return $offer->additional(JsonResponse::success());
        } catch (Exception $e) {
            return JsonResponse::respondError($e->getMessage());
        }
    }

    /**
     * العروض الشغالة دلوقتي (للـ POS وأي شاشة بيع).
     * بترجع بس: active + جوه الفترة (تاريخ+وقت) + لسه ما وصلتش للحد الأقصى للاستخدام.
     */
    public function active()
    {
        try {
            $offers = Offer::running()
                ->with('products:id')
                ->get()
                ->map(fn (Offer $o) => [
                    'id'             => $o->id,
                    'name'           => $o->name,
                    'name_ar'        => $o->name_ar,
                    'description'    => $o->description,
                    'discount_type'  => $o->discount_type,
                    'discount_value' => (float) $o->discount_value,
                    'min_quantity'   => (int) $o->min_quantity,
                    'start_at'       => $o->startsAt()?->toIso8601String(),
                    'end_at'         => $o->endsAt()?->toIso8601String(),
                    'remaining_uses' => $o->min_usage !== null
                        ? max(0, (int) $o->min_usage - (int) $o->current_uses)
                        : null,
                    'product_ids'    => $o->products->pluck('id')->values(),
                ])
                ->values();

            return response()->json([
                'status'  => true,
                'message' => 'Active offers fetched successfully',
                'data'    => $offers,
            ]);
        } catch (Exception $e) {
            return JsonResponse::respondError($e->getMessage());
        }
    }

    public function store(OfferRequest $request)
    {
        try {
            $data = $request->validated();

            // 🔥 فصل المنتجات
            $productIds = $data['product_ids'] ?? [];
            unset($data['product_ids']);

            // إنشاء العرض
            $offer = $this->crudRepository->create($data);

            // ربط المنتجات
            if (!empty($productIds)) {
                $offer->products()->sync($productIds);
            }

            activity()
                ->performedOn($offer)
                ->withProperties(['attributes' => $data])
                ->log('create');

            return new OfferResource($offer->load('products'));

        } catch (Exception $e) {
            return JsonResponse::respondError($e->getMessage());
        }
    }
    public function show(Offer $offer): ?\Illuminate\Http\JsonResponse
    {
        try {
            return JsonResponse::respondSuccess('Item Fetched Successfully', new OfferResource($offer));
        } catch (Exception $e) {
            return JsonResponse::respondError($e->getMessage());
        }
    }

    public function update(OfferRequest $request, Offer $offer)
    {
        try {
            $data = $request->validated();

            // 🔥 فصل المنتجات
            $productIds = $data['product_ids'] ?? null;
            unset($data['product_ids']);

            // تحديث العرض
            $this->crudRepository->update($data, $offer->id);

            // مزامنة المنتجات
            if (!is_null($productIds)) {
                $offer->products()->sync($productIds);
            }

            activity()
                ->performedOn($offer)
                ->withProperties(['attributes' => $data])
                ->log('update');

            return new OfferResource($offer->refresh()->load('products'));

        } catch (Exception $e) {
            return JsonResponse::respondError($e->getMessage());
        }
    }



    public function destroy(Request $request): ?\Illuminate\Http\JsonResponse
    {
        try {
            $this->crudRepository->deleteRecords('offers', $request['items']);
            return JsonResponse::respondSuccess(trans(JsonResponse::MSG_DELETED_SUCCESSFULLY));
        } catch (Exception $e) {
            return JsonResponse::respondError($e->getMessage());
        }
    }

    public function restore(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $this->crudRepository->restoreItem(Offer::class, $request['items']);
            return JsonResponse::respondSuccess(trans(JsonResponse::MSG_RESTORED_SUCCESSFULLY));
        } catch (Exception $e) {
            return JsonResponse::respondError($e->getMessage());
        }
    }




    public function forceDelete(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $this->crudRepository->deleteRecordsFinial(Offer::class, $request['items']);
            return JsonResponse::respondSuccess(trans(JsonResponse::MSG_FORCE_DELETED_SUCCESSFULLY));
        } catch (Exception $e) {
            return JsonResponse::respondError($e->getMessage());
        }
    }


    public function reports()
    {
        try {
            $now   = now()->format('Y-m-d H:i:s');
            $start = "TIMESTAMP(start_date, COALESCE(start_time, '00:00:00'))";
            $end   = "DATE_ADD(TIMESTAMP(end_date, COALESCE(end_time, '23:59:00')), INTERVAL 59 SECOND)";

            // إحصائيات الاستخدام الفعلي من الفواتير (كام مرة اتباع بالعرض وكام خصم اتدّى)
            $stats = InvoiceItem::query()
                ->whereNotNull('offer_id')
                ->selectRaw('offer_id, COUNT(DISTINCT invoice_id) as invoices_count, COUNT(*) as lines_count, SUM(quantity) as units_sold, SUM(discount_amount) as discount_given')
                ->groupBy('offer_id')
                ->get()
                ->keyBy('offer_id');

            // سطر لكل عرض: العدّاد الفعلي (current_uses) + إحصائيات الفواتير
            $usage = Offer::query()->get(['id', 'min_usage', 'current_uses'])->map(function (Offer $o) use ($stats) {
                $s = $stats->get($o->id);
                return [
                    'offer_id'       => (int) $o->id,
                    'current_uses'   => (int) $o->current_uses,
                    'min_usage'      => $o->min_usage,
                    'remaining_uses' => $o->min_usage !== null ? max(0, (int) $o->min_usage - (int) $o->current_uses) : null,
                    'invoices_count' => (int) ($s->invoices_count ?? 0),
                    'lines_count'    => (int) ($s->lines_count ?? 0),
                    'units_sold'     => (int) ($s->units_sold ?? 0),
                    'discount_given' => round((float) ($s->discount_given ?? 0), 2),
                ];
            })->values();

            return response()->json([
                'status' => true,
                'data'   => [
                    'total_offers'     => Offer::count(),
                    // شغالة فعلاً: active + جوه الوقت + لسه ما استنفدتش
                    'active_offers'    => Offer::running()->count(),
                    'scheduled_offers' => Offer::where('active', true)->whereRaw("$start > ?", [$now])->count(),
                    'expired_offers'   => Offer::whereRaw("$end < ?", [$now])->count(),
                    'exhausted_offers' => Offer::whereNotNull('min_usage')->whereColumn('current_uses', '>=', 'min_usage')->count(),
                    'discount_given'   => round((float) $stats->sum('discount_given'), 2),
                    'usage'            => $usage,
                ],
            ]);

        } catch (\Exception $e) {
            return JsonResponse::respondError($e->getMessage());
        }
    }


}