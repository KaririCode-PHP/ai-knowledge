#include <float.h>
#include <math.h>
#include <stdio.h>
#include <stdlib.h>
/* Diagnostic reference of the float accumulation in pgvector 1.0.0
   vecutils.c. Not a compiled PostgreSQL extension or runtime admission. */
static float dist(int n,float a,float b) {
 float sum=0;
 for(int i=0;i<n;i++){float d=a-b;sum+=d*d;}
 return sum;
}
int main(void){
 float bound=ldexpf(1.0f,54);
 float overflow=dist(1,FLT_MAX,-FLT_MAX);
 float square=dist(1,1e20f,-1e20f);
 float bounded=dist(16000,bound,-bound);
 printf("FLT_MAX=%a; finite inputs opposite FLT_MAX => %a\n",FLT_MAX,overflow);
 printf("finite inputs +/-1e20 => %a\n",square);
 printf("K1 bound +/-2^54, 16000 dimensions => %a; finite=%d\n",bounded,isfinite(bounded));
 if(!isinf(overflow)||!isinf(square)||!isfinite(bounded)) return EXIT_FAILURE;
 return EXIT_SUCCESS;
}
